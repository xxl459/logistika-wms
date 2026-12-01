<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class Shipment extends Model
{
    use HasFactory;

    protected $table = 'shipments';

    protected $guarded = ['id'];

    protected function casts(): array
    {
        return ['quantity' => 'decimal:3', 'dispatched_at' => 'datetime'];
    }

    public function order(): BelongsTo
    {
        return $this->belongsTo(Order::class);
    }

    public function creator(): BelongsTo
    {
        return $this->belongsTo(User::class, 'created_by');
    }

    public function departureApproved(): bool
    {
        $checks = Inspection::withTrashed()->where('shipment_id', $this->id)->whereNotNull('submitted_at')->get();

        return $checks->isNotEmpty() && ! $checks->contains('status', 'Failed') && $checks->contains('status', 'Approved');
    }
}
