<?php
namespace App\Models;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\SoftDeletes;
class InspectionAttachment extends Model {

protected $table='inspection_attachments';
protected $guarded=['id'];
public function inspectionAnswer() { return $this->belongsTo(InspectionAnswer::class, 'inspection_answer_id'); }
}
