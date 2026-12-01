<?php
namespace App\Models;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\SoftDeletes;
class Drum extends Model {

protected $table='drums';
protected $guarded=['id'];
public function pallet() { return $this->belongsTo(Pallet::class, 'pallet_id'); }
public function stockAllocations() { return $this->hasMany(StockAllocation::class, 'drum_id'); }
public function inventoryMovements() { return $this->hasMany(InventoryMovement::class, 'drum_id'); }
}
