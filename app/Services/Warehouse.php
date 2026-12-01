<?php
namespace App\Services;

use App\Models\{Batch,Cargo,DispatchLoad,Drum,InventoryCount,InventoryMovement,Order,OrderItem,Pallet,Shipment,StockAllocation,User};
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

class Warehouse
{
    public static function require(bool $condition,string $message):void
    {
        if (!$condition) throw ValidationException::withMessages(['operation'=>$message]);
    }

    private function move(Drum $drum,string $kind,User $user,?Order $order=null,?Shipment $shipment=null):void
    {
        InventoryMovement::create(['drum_id'=>$drum->id,'kind'=>$kind,'weight_kg'=>$drum->weight_kg,'location'=>$drum->pallet->location,'order_id'=>$order?->id,'shipment_id'=>$shipment?->id,'user_id'=>$user->id]);
    }

    public function receive(array $data,User $user):Cargo
    {
        return DB::transaction(function() use($data,$user){
            $cargo=Cargo::create(['reference'=>$data['reference'],'received_by'=>$user->id]);
            $batch=Batch::create(['reference'=>$data['batch'],'product_id'=>$data['product_id'],'cargo_id'=>$cargo->id,'expires_on'=>$data['expires_on']??null]);
            for($p=1;$p<=$data['pallets'];$p++){
                $pallet=Pallet::create(['batch_id'=>$batch->id,'reference'=>$batch->reference.'-P'.$p,'location'=>$data['location']]);
                for($n=1;$n<=$data['per_pallet'];$n++){
                    $drum=Drum::create(['pallet_id'=>$pallet->id,'reference'=>$pallet->reference.'-D'.$n,'weight_kg'=>$data['weight_kg'],'state'=>'available']);
                    $this->move($drum,'Received',$user);
                }
            }
            return $cargo;
        });
    }

    public function reserve(Order $order,User $user):void
    {
        DB::transaction(function()use($order,$user){
            $order=Order::lockForUpdate()->findOrFail($order->id);
            self::require($order->status==='Pending','Only pending orders can be reserved.');
            foreach($order->orderItems as $item){
                $drums=Drum::whereHas('pallet',fn($q)=>$q->where('batch_id',$item->batch_id))->where('state','available')->orderBy('id')->limit($item->quantity)->lockForUpdate()->get();
                self::require($drums->count()===$item->quantity,'Insufficient stock in the allocated batch.');
                foreach($drums as $drum){
                    StockAllocation::create(['order_item_id'=>$item->id,'drum_id'=>$drum->id]);
                    $drum->update(['state'=>'reserved']);
                    $this->move($drum,'Reserved',$user,$order);
                }
            }
            $order->update(['status'=>'Reserved']);
        },3);
    }

    public function pick(Order $order,string $reference,User $user):void
    {
        DB::transaction(function()use($order,$reference,$user){
            $order=Order::lockForUpdate()->findOrFail($order->id);
            $drum=Drum::whereReference($reference)->lockForUpdate()->first();
            self::require((bool)$drum,'Unknown drum identifier.');
            $items=$order->orderItems;
            self::require($items->contains('batch_id',$drum->pallet->batch_id),'Wrong batch for this order.');
            $allocation=StockAllocation::whereIn('order_item_id',$items->modelKeys())->where('drum_id',$drum->id)->whereNull('released_at')->lockForUpdate()->first();
            self::require((bool)$allocation,'This drum is not allocated to the order.');
            self::require(!$allocation->picked_at && $drum->state==='reserved','This drum has already been picked.');
            $allocation->update(['picked_at'=>now(),'picked_by'=>$user->id]);
            $drum->update(['state'=>'picked']);
            $this->move($drum,'Picked',$user,$order);
            if(!StockAllocation::whereIn('order_item_id',$items->modelKeys())->whereNull('picked_at')->exists()){
                $order->update(['status'=>'Ready']);
                $order->shipments()->update(['status'=>'Ready']);
            }
        },3);
    }

    public function dispatch(DispatchLoad $load,User $user):void
    {
        DB::transaction(function()use($load,$user){
            $load=DispatchLoad::lockForUpdate()->findOrFail($load->id);
            self::require($load->status==='Pending','Load already dispatched.');
            $shipments=$load->shipments()->orderBy('id')->lockForUpdate()->get();
            self::require($shipments->isNotEmpty(),'Assign at least one shipment.');
            foreach($shipments as $shipment){
                $order=Order::lockForUpdate()->findOrFail($shipment->order_id);
                self::require($order->status==='Ready','Complete picking for every shipment first.');
                foreach(StockAllocation::whereIn('order_item_id',$order->orderItems()->pluck('id'))->lockForUpdate()->get() as $allocation){
                    $drum=Drum::lockForUpdate()->findOrFail($allocation->drum_id);
                    self::require($drum->state==='picked' && (bool)$allocation->picked_at,'Unpicked allocation.');
                    $drum->update(['state'=>'dispatched']);
                    $allocation->update(['released_at'=>now()]);
                    $this->move($drum,'Dispatched',$user,$order,$shipment);
                }
                $shipment->update(['status'=>'Dispatched','dispatched_at'=>now()]);
                $order->update(['status'=>'Dispatched']);
            }
            $load->update(['status'=>'Awaiting inspection','dispatched_at'=>now()]);
        },3);
    }

    public function balances():array
    {
        $states=Drum::selectRaw('state, SUM(weight_kg) AS kg')->groupBy('state')->pluck('kg','state');
        $reserved=($states['reserved']??0)+($states['picked']??0);
        $available=$states['available']??0;
        return ['Physical'=>$reserved+$available,'Reserved'=>$reserved,'Available'=>$available,'Dispatched'=>$states['dispatched']??0];
    }

    public function count(array $data,User $user):InventoryCount
    {
        return DB::transaction(function()use($data,$user){
            $drums=Drum::whereHas('pallet',fn($q)=>$q->where('location',$data['location']))->where('state','!=','dispatched')->lockForUpdate()->get();
            return InventoryCount::create($data+['expected_drums'=>$drums->count(),'expected_kg'=>$drums->sum('weight_kg'),'user_id'=>$user->id]);
        });
    }
}
