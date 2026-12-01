<?php
namespace App\Services;
use App\Models\{User,Store,Product,Order,TestCase as Scenario,TestExecution,Defect};
class Resources
{
    public const MODELS=['users'=>User::class,'stores'=>Store::class,'products'=>Product::class,'orders'=>Order::class,'test-cases'=>Scenario::class,'executions'=>TestExecution::class,'defects'=>Defect::class];
    public static function fields(string $type):array
    {
        $text='required|string|max:4000';
        $name='required|string|max:150';
        return match($type){
            'users'=>['name'=>$name,'email'=>'required|email|max:254','password'=>'nullable|string|min:12|max:128','role'=>'required|in:administrator,inspector,store','store_id'=>'nullable|required_if:role,store|exists:stores,id,deleted_at,NULL'],
            'stores'=>['name'=>$name],
            'products'=>array_fill_keys(['name','un_number','shipping_name','hazard_class','packing_group','tunnel_code'],$name),
            'orders'=>['reference'=>$name,'store_id'=>'required|exists:stores,id,deleted_at,NULL','shipment_reference'=>$name,'batch_id'=>'required|exists:batches,id','quantity'=>'required|integer|min:1|max:100000'],
            'test-cases'=>['reference'=>$name,'module'=>$name,'procedure'=>$text,'expected'=>$text,'requirement'=>$name,'priority'=>'required|in:Must,Should'],
            'executions'=>['test_case_id'=>'required|exists:test_cases,id,deleted_at,NULL','result'=>'required|in:Not Tested,Pass,Fail,Blocked','actual'=>$text],
            'defects'=>['reference'=>$name,'test_case_id'=>'required|exists:test_cases,id,deleted_at,NULL','execution_id'=>'nullable|exists:test_executions,id','happened'=>$text,'severity'=>'required|in:critical,minor','status'=>'required|in:Open,In Progress,Fixed,Retesting,Closed,Reopened','assigned_to'=>'required|exists:users,id,active,1','fix'=>'nullable|string|max:4000','retest_result'=>'nullable|in:Pass,Fail,Blocked','notes'=>'nullable|string|max:4000']
        };
    }
    public static function path(string $type):string {return (in_array($type,['test-cases','executions','defects'])?'/testing/':'/').$type;}
}
