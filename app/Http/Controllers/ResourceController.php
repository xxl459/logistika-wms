<?php
namespace App\Http\Controllers;
use App\Models\{ActivityLog,Batch,Defect,DefectHistory,Order,Product,Shipment,Store,TestCase as Scenario,TestExecution,User};
use App\Services\{Resources,Warehouse};
use Illuminate\Http\Request;
use Illuminate\Support\Facades\{DB,Gate};
use Illuminate\Validation\Rule;

class ResourceController extends Controller
{
    private function info(Request $request):array {
        $type=$request->route()->defaults['module'];
        return [$type,Resources::MODELS[$type],Resources::path($type)];
    }
    private function authorizeRead(string $type,$record=null):void {
        $area=$type==='orders' && auth()->user()->role==='store'?'orders':(in_array($type,['orders','products'])?'view':'admin');
        Gate::authorize('warehouse-access',array_filter([$area,$record]));
    }
    public function index(Request $request){
        [$type,$model,$path]=$this->info($request);$this->authorizeRead($type);
        $query=$model::query();if($type==='orders' && $request->user()->role==='store')$query->where('store_id',$request->user()->store_id);
        $fields=array_keys(Resources::fields($type));
        $search=match($type){'users','stores','products'=>'name','executions'=>'actual',default=>'reference'};
        if($request->filled('q'))$query->where($search,'like','%'.$request->string('q').'%');
        $filter=match($type){'users'=>'role','orders','defects'=>'status','test-cases'=>'priority','executions'=>'result',default=>null};
        if($filter && $request->filled('filter'))$query->where($filter,$request->string('filter'));
        return view('records.index',compact('type','path','filter','search')+['rows'=>$query->orderByDesc('id')->paginate(40)->withQueryString()]);
    }
    public function show(Request $r,$id){
        [$type,$model,$path]=$this->info($r);$record=$model::findOrFail($id);$this->authorizeRead($type,$record);
        return view('records.show',compact('type','record','path'));
    }
    public function form(Request $r,$id=null){
        [$type,$model,$path]=$this->info($r);Gate::authorize('warehouse-access',['admin']);
        $record=$id?$model::findOrFail($id):new $model;
        $options=['role'=>['administrator'=>'Administrator','inspector'=>'Warehouse Inspector','store'=>'Store User'],'store_id'=>Store::pluck('name','id'),'batch_id'=>Batch::pluck('reference','id'),'test_case_id'=>Scenario::pluck('reference','id'),'execution_id'=>TestExecution::whereResult('Fail')->pluck('id','id'),'assigned_to'=>User::whereActive(true)->pluck('name','id')];
        foreach(Resources::fields($type) as $key=>$rule)if(preg_match('/(?:^|\\|)in:([^|]+)/',$rule,$m) && !isset($options[$key])){$values=explode(',',$m[1]);$options[$key]=array_combine($values,$values);}
        return view('records.form',compact('type','record','path','options')+['fields'=>Resources::fields($type)]);
    }
    public function save(Request $r,$id=null){
        [$type,$model,$path]=$this->info($r);Gate::authorize('warehouse-access',['admin']);
        $record=$id?$model::findOrFail($id):new $model;
        $rules=Resources::fields($type);
        $key=match($type){'users'=>'email','stores','products'=>'name','executions'=>null,default=>'reference'};
        if($key)$rules[$key]=[$rules[$key],Rule::unique($record->getTable(),$key)->ignore($record->id)];
        if($type==='users'&&!$id)$rules['password']='required|string|min:12|max:128';
        if($type==='orders')$rules['shipment_reference']=['required','string','max:150',Rule::unique('shipments','reference')->ignore($record->shipments()->value('id'))];
        $data=$r->validate($rules);
        DB::transaction(function()use(&$record,$data,$type,$r,$id){
            if($id)$record=$record->newQuery()->lockForUpdate()->findOrFail($id);
            if($type==='users'){
                if(empty($data['password']))unset($data['password']);
                if($data['role']!=='store')$data['store_id']=null;
                Warehouse::require(!$id || $id!=$r->user()->id || $data['role']==='administrator','Keep your own administrator access.');
            }
            if($type==='orders'){
                Warehouse::require(!$id || $record->status==='Pending','Only pending orders can be edited.');
                $record->fill(['reference'=>$data['reference'],'store_id'=>$data['store_id'],'status'=>'Pending'])->save();
                $record->orderItems()->updateOrCreate([],['batch_id'=>$data['batch_id'],'quantity'=>$data['quantity']]);
                $record->shipments()->updateOrCreate([],['reference'=>$data['shipment_reference'],'store_id'=>$data['store_id'],'status'=>'Pending']);return;
            }
            if($type==='executions'){
                if($id){ActivityLog::create(['user_id'=>$r->user()->id,'action'=>'Superseded execution','resource'=>$record->toJson()]);$record->delete();$record=new TestExecution;}
                $data['user_id']=$r->user()->id;
            }
            if($type==='defects'){
                if(!empty($data['execution_id'])) Warehouse::require(TestExecution::withTrashed()->whereKey($data['execution_id'])->whereTestCaseId($data['test_case_id'])->whereResult('Fail')->exists(),'Select a failed execution from this test case.');
                if(!$id){Warehouse::require($data['status']==='Open','New defects must be open.');$data['created_by']=$r->user()->id;}
                if(in_array($data['status'],['Fixed','Retesting','Closed'])){Warehouse::require(filled($data['fix']),'Record the implemented fix.');$data['fixed_at']=$record->fixed_at??now();}
                if($data['status']==='Closed'){
                    $latest=TestExecution::whereTestCaseId($data['test_case_id'])->latest('id')->first();
                    Warehouse::require($record->fixed_at && $latest && $latest->created_at>=$record->fixed_at && $latest->result==='Pass' && $data['retest_result']==='Pass','Record a passing execution after the fix before closing.');$data['retested_at']=now();
                }
                if($data['status']==='Reopened'){ $data['fixed_at']=null;$data['retested_at']=null;}
            }
            $record->fill($data)->save();
            if($type==='defects')DefectHistory::create(['defect_id'=>$record->id,'user_id'=>$r->user()->id,'snapshot'=>$record->toJson()]);
        });
        return redirect($path.'/'.$record->id)->with('success','Record saved.');
    }
    public function destroy(Request $r,$id){
        [$type,$model,$path]=$this->info($r);Gate::authorize('warehouse-access',['admin']);
        DB::transaction(function()use($model,$type,$id,$r){
            $record=$model::lockForUpdate()->findOrFail($id);
            if($type==='users'){Warehouse::require($id!=$r->user()->id,'You cannot deactivate your own account.');$record->update(['active'=>false]);return;}
            if($type==='stores')Warehouse::require(!User::whereStoreId($id)->exists() && !Shipment::whereStoreId($id)->exists(),'This store has linked records.');
            if($type==='products')Warehouse::require(!Batch::whereProductId($id)->exists(),'This product has received stock.');
            if($type==='orders'){Warehouse::require($record->status==='Pending','Only pending orders may be cancelled.');$record->shipments()->update(['status'=>'Cancelled']);}
            if($type==='defects')Warehouse::require($record->status==='Closed','Close the defect before archiving.');
            if($type==='test-cases')Warehouse::require(!TestExecution::withTrashed()->whereTestCaseId($id)->exists() && !Defect::withTrashed()->whereTestCaseId($id)->exists(),'This case has recorded history.');
            $record->delete();
        });return redirect($path)->with('success','Record archived.');
    }
    public function acceptance(){
        Gate::authorize('warehouse-access',['admin']);$cases=Scenario::with(['testExecutions'=>fn($q)=>$q->latest('id')])->get();
        $counts=array_fill_keys(['Pass','Fail','Blocked','Not Tested'],0);$must=0;$passing=0;
        foreach($cases as $case){$result=$case->testExecutions->first()?->result??'Not Tested';$counts[$result]++;if($case->priority==='Must'){$must++;$passing+=(int)($result==='Pass');}}
        $critical=Defect::whereSeverity('critical')->where('status','!=','Closed')->count();
        $status=$must && $passing===$must && !$critical?'Accepted':($cases->count()>$counts['Not Tested']?'In Progress':'Not Ready');
        return view('acceptance',compact('cases','counts','critical','status'));
    }
}
