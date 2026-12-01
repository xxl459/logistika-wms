<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;

class StorageLocation extends Model
{
    use HasFactory;

    protected $table = 'storage_locations';

    protected $guarded = ['id'];

    public function batches(): HasMany
    {
        return $this->hasMany(Batch::class);
    }
}
