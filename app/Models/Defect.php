<?php
namespace App\Models;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\SoftDeletes;
class Defect extends Model {
use SoftDeletes;
protected $table='defects';
protected $guarded=['id'];
public function testCase() { return $this->belongsTo(TestCase::class, 'test_case_id'); }
public function execution() { return $this->belongsTo(TestExecution::class, 'execution_id'); }
public function assignedTo() { return $this->belongsTo(User::class, 'assigned_to'); }
public function createdBy() { return $this->belongsTo(User::class, 'created_by'); }
public function defectHistorys() { return $this->hasMany(DefectHistory::class, 'defect_id'); }
}
