<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class SensorMeasurement extends Model
{
    protected $guarded = ['id'];

    protected function casts(): array
    {
        return ['recorded_at' => 'datetime', 'temperature' => 'decimal:2', 'humidity' => 'decimal:2'];
    }
}
