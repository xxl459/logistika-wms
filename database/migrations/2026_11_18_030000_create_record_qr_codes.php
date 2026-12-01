<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('record_qr_codes', function (Blueprint $t): void {
            $t->id();
            $t->uuid('token')->unique();
            $t->string('record_type');
            $t->unsignedBigInteger('record_id');
            $t->unique(['record_type', 'record_id']);
            $t->timestamps();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('record_qr_codes');
    }
};
