<?php

namespace Database\Seeders;

use App\Models\Cargo;
use App\Models\Order;
use App\Models\Product;
use App\Models\StorageLocation;
use App\Models\User;
use App\Services\WarehouseService;
use Illuminate\Database\Seeder;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

/** Repeatable: preserves any subsequent UI picking, cancellations, and dispatch history. */
class WarehouseDemoSeeder extends Seeder
{
    public function run(): void
    {
        DB::transaction(function (): void {
            $actor = User::where('active', true)->orderBy('id')->first() ?? User::create([
                'name' => 'Warehouse Demo Operator', 'email' => 'warehouse-demo-'.Str::uuid().'@example.test',
                'password' => Str::random(64), 'role' => User::ROLE_EMPLOYEE, 'active' => true,
            ]);
            $service = app(WarehouseService::class);
            $product = Product::firstOrCreate(['sku' => 'DEMO-250KG'], ['name' => 'Demo bulk product', 'description' => '60 drums of 250 kg on 30 pallets. Metadata only.']);
            Product::whereKey($product->id)->lockForUpdate()->firstOrFail();
            $location = StorageLocation::firstOrCreate(['name' => 'Demo A-01']);
            $reference = '00000000-0000-4000-8000-000000015000';
            $cargo = Cargo::where('reference', $reference)->first();
            if (! $cargo) {
                $cargo = $service->registerCargo(['supplier_name' => 'Demo Supplier', 'arrival_date' => now()->toDateString(), 'pallet_count' => 30, 'drum_count' => 60, 'items' => [['product_id' => $product->id, 'storage_location_id' => $location->id, 'reference' => 'DEMO-BATCH-15000', 'quantity' => '15000.000']]], $actor);
                $cargo->update(['reference' => $reference]);
                $service->receive($cargo, $actor);
            }
            foreach ([1 => '5000.000', 2 => '4000.000', 3 => '3000.000'] as $store => $quantity) {
                $reference = '00000000-0000-4000-8000-00000000000'.$store;
                if (Order::where('reference', $reference)->exists()) {
                    continue;
                }
                $order = $service->saveOrder(['store_name' => 'Store '.$store, 'items' => [['product_id' => $product->id, 'quantity' => $quantity]]], $actor);
                $order->update(['reference' => $reference]);
                $service->reserve($order, [['order_item_id' => $order->items()->sole()->id, 'batch_id' => $cargo->batches()->sole()->id, 'quantity' => $quantity]], $actor);
            }
        }, 3);
    }
}
