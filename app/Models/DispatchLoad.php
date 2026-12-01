<?php
namespace App\Models;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\SoftDeletes;
class DispatchLoad extends Model {

protected $table='dispatch_loads';
protected $guarded=['id'];
public function shipments() { return $this->hasMany(Shipment::class, 'dispatch_load_id'); }
public function inspectionChecklists() { return $this->hasMany(InspectionChecklist::class, 'dispatch_load_id'); }
}
