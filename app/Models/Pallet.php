<?php
namespace App\Models;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\SoftDeletes;
class Pallet extends Model {

protected $table='pallets';
protected $guarded=['id'];
public function batch() { return $this->belongsTo(Batch::class, 'batch_id'); }
public function drums() { return $this->hasMany(Drum::class, 'pallet_id'); }
}
