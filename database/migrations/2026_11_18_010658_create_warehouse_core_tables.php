<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('products', function (Blueprint $t): void {
            $t->id();
            $t->string('sku')->unique();
            $t->string('name');
            $t->text('description')->nullable();
            $t->string('unit', 8)->default('kg');
            $t->timestamps();
        });
        Schema::create('storage_locations', function (Blueprint $t): void {
            $t->id();
            $t->string('name')->unique();
            $t->timestamps();
        });
        Schema::create('stores', function (Blueprint $t): void {
            $t->id();
            $t->string('name')->unique();
            $t->timestamps();
        });
        Schema::create('cargo', function (Blueprint $t): void {
            $t->id();
            $t->uuid('reference')->unique();
            $t->string('supplier_name');
            $t->date('arrival_date');
            $t->foreignId('created_by')->constrained('users')->restrictOnDelete();
            $t->timestamp('received_at')->nullable();
            $t->unsignedInteger('pallet_count')->nullable();
            $t->unsignedInteger('drum_count')->nullable();
            $t->timestamps();
        });
        Schema::create('batches', function (Blueprint $t): void {
            $t->id();
            $t->foreignId('cargo_id')->constrained('cargo')->restrictOnDelete();
            $t->foreignId('product_id')->constrained()->restrictOnDelete();
            $t->foreignId('storage_location_id')->constrained()->restrictOnDelete();
            $t->string('reference');
            $t->decimal('received_quantity', 14, 3);
            $t->decimal('physical_quantity', 14, 3)->default(0);
            $t->timestamps();
            $t->unique(['cargo_id', 'reference']);
        });
        Schema::create('orders', function (Blueprint $t): void {
            $t->id();
            $t->uuid('reference')->unique();
            $t->foreignId('store_id')->constrained()->restrictOnDelete();
            $t->enum('status', ['Pending', 'Picking', 'Ready', 'Dispatched', 'Cancelled'])->default('Pending')->index();
            $t->foreignId('created_by')->constrained('users')->restrictOnDelete();
            $t->foreignId('cancelled_by')->nullable()->constrained('users')->restrictOnDelete();
            $t->timestamp('cancelled_at')->nullable();
            $t->foreignId('picked_by')->nullable()->constrained('users')->restrictOnDelete();
            $t->timestamp('picked_at')->nullable();
            $t->timestamps();
        });
        Schema::create('order_items', function (Blueprint $t): void {
            $t->id();
            $t->foreignId('order_id')->constrained()->restrictOnDelete();
            $t->foreignId('product_id')->constrained()->restrictOnDelete();
            $t->decimal('quantity', 14, 3);
            $t->timestamps();
            $t->unique(['order_id', 'product_id']);
        });
        Schema::create('stock_allocations', function (Blueprint $t): void {
            $t->id();
            $t->foreignId('order_item_id')->constrained()->restrictOnDelete();
            $t->foreignId('batch_id')->constrained()->restrictOnDelete();
            $t->decimal('quantity', 14, 3);
            $t->enum('status', ['active', 'released', 'fulfilled'])->default('active')->index();
            $t->foreignId('created_by')->constrained('users')->restrictOnDelete();
            $t->timestamps();
            $t->index(['batch_id', 'status']);
        });
        Schema::create('shipments', function (Blueprint $t): void {
            $t->id();
            $t->uuid('reference')->unique();
            $t->foreignId('order_id')->unique()->constrained()->restrictOnDelete();
            $t->decimal('quantity', 14, 3);
            $t->foreignId('created_by')->constrained('users')->restrictOnDelete();
            $t->timestamp('dispatched_at');
            $t->timestamps();
        });
        Schema::create('inventory_movements', function (Blueprint $t): void {
            $t->id();
            $t->foreignId('batch_id')->constrained()->restrictOnDelete();
            $t->foreignId('order_id')->nullable()->constrained()->restrictOnDelete();
            $t->enum('type', ['receiving', 'reservation', 'release', 'dispatch']);
            $t->decimal('quantity', 14, 3);
            $t->foreignId('created_by')->constrained('users')->restrictOnDelete();
            $t->timestamps();
        });
        DB::statement('ALTER TABLE batches ADD CONSTRAINT batch_stock_nonnegative CHECK (physical_quantity >= 0 AND received_quantity > 0 AND physical_quantity <= received_quantity)');
        foreach (['order_items', 'stock_allocations', 'shipments', 'inventory_movements'] as $table) {
            DB::statement("ALTER TABLE {$table} ADD CONSTRAINT {$table}_quantity_positive CHECK (quantity > 0)");
        }
    }

    public function down(): void
    {
        foreach (['inventory_movements', 'shipments', 'stock_allocations', 'order_items', 'orders', 'batches', 'cargo', 'stores', 'storage_locations', 'products'] as $table) {
            Schema::dropIfExists($table);
        }
    }
};
