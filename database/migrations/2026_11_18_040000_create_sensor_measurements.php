<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('sensor_measurements', function (Blueprint $t): void {
            $t->id();
            $t->string('device_id', 100)->index();
            $t->decimal('temperature', 6, 2);
            $t->decimal('humidity', 5, 2);
            $t->timestamp('recorded_at')->index();
            $t->enum('source', ['simulated', 'physical']);
            $t->timestamps();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('sensor_measurements');
    }
};
