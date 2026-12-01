<?php
namespace App\Models;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\SoftDeletes;
class DefectHistory extends Model {

protected $table='defect_history';
protected $guarded=['id'];
public function defect() { return $this->belongsTo(Defect::class, 'defect_id'); }
public function user() { return $this->belongsTo(User::class, 'user_id'); }
}
