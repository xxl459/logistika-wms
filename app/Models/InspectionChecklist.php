<?php
namespace App\Models;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\SoftDeletes;
class InspectionChecklist extends Model {
use SoftDeletes;
protected $table='inspection_checklists';
protected $guarded=['id'];
public function cargo() { return $this->belongsTo(Cargo::class, 'cargo_id'); }
public function dispatchLoad() { return $this->belongsTo(DispatchLoad::class, 'dispatch_load_id'); }
public function user() { return $this->belongsTo(User::class, 'user_id'); }
public function inspectionAnswers() { return $this->hasMany(InspectionAnswer::class, 'inspection_checklist_id'); }
public function inspectionAuditLogs() { return $this->hasMany(InspectionAuditLog::class, 'inspection_checklist_id'); }
}
