<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

class Cargo extends Model
{
    use HasFactory;

    protected $table = 'cargo';

    protected $guarded = ['id'];

    protected function casts(): array
    {
        return ['arrival_date' => 'date', 'received_at' => 'datetime'];
    }

    public function batches(): HasMany
    {
        return $this->hasMany(Batch::class);
    }

    public function creator(): BelongsTo
    {
        return $this->belongsTo(User::class, 'created_by');
    }
}
