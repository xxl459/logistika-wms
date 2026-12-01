<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('inspections', function (Blueprint $t): void {
            $t->id();
            $t->string('type');
            $t->foreignId('cargo_id')->nullable()->constrained('cargo')->restrictOnDelete();
            $t->foreignId('shipment_id')->nullable()->constrained()->restrictOnDelete();
            $t->foreignId('user_id')->constrained()->restrictOnDelete();
            $t->string('status')->default('Draft');
            $t->json('answers');
            $t->string('signature_name')->nullable();
            $t->timestamp('submitted_at')->nullable();
            $t->timestamps();
            $t->softDeletes();
        });
        Schema::create('inspection_revisions', function (Blueprint $t): void {
            $t->id();
            $t->foreignId('inspection_id')->constrained()->restrictOnDelete();
            $t->foreignId('user_id')->constrained()->restrictOnDelete();
            $t->string('action');
            $t->json('snapshot');
            $t->timestamps();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('inspection_revisions');
        Schema::dropIfExists('inspections');
    }
};
