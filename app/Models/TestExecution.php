<?php
namespace App\Models;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\SoftDeletes;
class TestExecution extends Model {
use SoftDeletes;
protected $table='test_executions';
protected $guarded=['id'];
public function testCase() { return $this->belongsTo(TestCase::class, 'test_case_id'); }
public function user() { return $this->belongsTo(User::class, 'user_id'); }
public function defects() { return $this->hasMany(Defect::class, 'execution_id'); }
}
