<?php
namespace App\Models;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\SoftDeletes;
class TestCase extends Model {
use SoftDeletes;
protected $table='test_cases';
protected $guarded=['id'];
public function testExecutions() { return $this->hasMany(TestExecution::class, 'test_case_id'); }
public function defects() { return $this->hasMany(Defect::class, 'test_case_id'); }
}
