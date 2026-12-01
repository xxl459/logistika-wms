<?php
namespace App\Models;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\SoftDeletes;
class InspectionAnswer extends Model {

protected $table='inspection_answers';
protected $guarded=['id'];
public function inspectionChecklist() { return $this->belongsTo(InspectionChecklist::class, 'inspection_checklist_id'); }
public function inspectionAttachments() { return $this->hasMany(InspectionAttachment::class, 'inspection_answer_id'); }
}
