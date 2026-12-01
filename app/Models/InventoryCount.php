<?php
namespace App\Models;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\SoftDeletes;
class InventoryCount extends Model {

protected $table='inventory_counts';
protected $guarded=['id'];
public function user() { return $this->belongsTo(User::class, 'user_id'); }
}
