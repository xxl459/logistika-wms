<?php
namespace App\Models;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\SoftDeletes;
class InspectionAuditLog extends Model {

protected $table='inspection_audit_logs';
protected $guarded=['id'];
public function inspectionChecklist() { return $this->belongsTo(InspectionChecklist::class, 'inspection_checklist_id'); }
public function user() { return $this->belongsTo(User::class, 'user_id'); }
}
