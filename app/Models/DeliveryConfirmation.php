<?php
namespace App\Models;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\SoftDeletes;
class DeliveryConfirmation extends Model {

protected $table='delivery_confirmations';
protected $guarded=['id'];
public function shipment() { return $this->belongsTo(Shipment::class, 'shipment_id'); }
public function user() { return $this->belongsTo(User::class, 'user_id'); }
}
