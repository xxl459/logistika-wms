<?php
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;
return new class extends Migration {
public function up():void {
Schema::create('stores', function (Blueprint $t) {
$t->id();
$t->string('name')->unique();
$t->softDeletes();
$t->timestamps();
});
Schema::table('users', function(Blueprint $t){$t->string('role')->default('store'); $t->foreignId('store_id')->nullable()->constrained(); $t->boolean('active')->default(true);});
Schema::create('products', function (Blueprint $t) {
$t->id();
$t->string('name')->unique();
$t->string('un_number');
$t->string('shipping_name');
$t->string('hazard_class');
$t->string('packing_group');
$t->string('tunnel_code');
$t->softDeletes();
$t->timestamps();
});
Schema::create('cargos', function (Blueprint $t) {
$t->id();
$t->string('reference')->unique();
$t->foreignId('received_by')->constrained('users');
$t->timestamps();
});
Schema::create('batches', function (Blueprint $t) {
$t->id();
$t->string('reference')->unique();
$t->foreignId('cargo_id')->constrained('cargos');
$t->foreignId('product_id')->constrained('products');
$t->date('expires_on')->nullable();
$t->timestamps();
});
Schema::create('pallets', function (Blueprint $t) {
$t->id();
$t->string('reference')->unique();
$t->foreignId('batch_id')->constrained('batches');
$t->string('location')->index();
$t->timestamps();
});
Schema::create('drums', function (Blueprint $t) {
$t->id();
$t->string('reference')->unique();
$t->foreignId('pallet_id')->constrained('pallets');
$t->decimal('weight_kg', 14, 3);
$t->string('state')->index();
$t->timestamps();
});
Schema::create('orders', function (Blueprint $t) {
$t->id();
$t->string('reference')->unique();
$t->foreignId('store_id')->constrained('stores');
$t->string('status')->index();
$t->softDeletes();
$t->timestamps();
});
Schema::create('order_items', function (Blueprint $t) {
$t->id();
$t->foreignId('order_id')->constrained('orders');
$t->foreignId('batch_id')->constrained('batches');
$t->unsignedInteger('quantity');
$t->timestamps();
});
Schema::create('dispatch_loads', function (Blueprint $t) {
$t->id();
$t->string('reference')->unique();
$t->string('vehicle');
$t->string('driver');
$t->string('certificate');
$t->string('status')->index();
$t->timestamp('dispatched_at')->nullable();
$t->timestamps();
});
Schema::create('shipments', function (Blueprint $t) {
$t->id();
$t->string('reference')->unique();
$t->foreignId('order_id')->constrained('orders');
$t->unique('order_id');
$t->foreignId('store_id')->constrained('stores');
$t->foreignId('dispatch_load_id')->nullable()->constrained('dispatch_loads');
$t->string('status')->index();
$t->timestamp('dispatched_at')->nullable();
$t->timestamp('delivered_at')->nullable();
$t->timestamps();
});
Schema::create('stock_allocations', function (Blueprint $t) {
$t->id();
$t->foreignId('order_item_id')->constrained('order_items');
$t->foreignId('drum_id')->constrained('drums');
$t->timestamp('picked_at')->nullable();
$t->foreignId('picked_by')->nullable()->constrained('users');
$t->timestamp('released_at')->nullable();
$t->timestamps();
});
Schema::create('delivery_confirmations', function (Blueprint $t) {
$t->id();
$t->foreignId('shipment_id')->constrained('shipments');
$t->unique('shipment_id');
$t->foreignId('user_id')->constrained('users');
$t->string('path');
$t->timestamps();
});
Schema::create('inventory_movements', function (Blueprint $t) {
$t->id();
$t->foreignId('drum_id')->constrained('drums');
$t->foreignId('shipment_id')->nullable()->constrained('shipments');
$t->foreignId('order_id')->nullable()->constrained('orders');
$t->foreignId('user_id')->constrained('users');
$t->string('kind')->index();
$t->decimal('weight_kg', 14, 3);
$t->string('location')->index();
$t->timestamps();
});
Schema::create('inventory_counts', function (Blueprint $t) {
$t->id();
$t->string('location')->index();
$t->unsignedInteger('expected_drums');
$t->unsignedInteger('counted_drums');
$t->decimal('expected_kg', 14, 3);
$t->decimal('counted_kg', 14, 3);
$t->foreignId('user_id')->constrained('users');
$t->timestamps();
});
Schema::create('inspection_checklists', function (Blueprint $t) {
$t->id();
$t->string('kind')->index();
$t->foreignId('cargo_id')->nullable()->constrained('cargos');
$t->foreignId('dispatch_load_id')->nullable()->constrained('dispatch_loads');
$t->foreignId('user_id')->constrained('users');
$t->string('signature')->nullable();
$t->string('status')->index();
$t->boolean('review');
$t->timestamp('submitted_at')->nullable();
$t->softDeletes();
$t->timestamps();
});
Schema::create('inspection_answers', function (Blueprint $t) {
$t->id();
$t->foreignId('inspection_checklist_id')->constrained('inspection_checklists');
$t->unsignedInteger('position');
$t->text('question');
$t->string('answer')->nullable();
$t->text('remarks')->nullable();
$t->unique(['inspection_checklist_id','position']);
$t->timestamps();
});
Schema::create('inspection_attachments', function (Blueprint $t) {
$t->id();
$t->foreignId('inspection_answer_id')->constrained('inspection_answers');
$t->string('path');
$t->string('name');
$t->timestamps();
});
Schema::create('inspection_audit_logs', function (Blueprint $t) {
$t->id();
$t->foreignId('inspection_checklist_id')->constrained('inspection_checklists');
$t->foreignId('user_id')->constrained('users');
$t->string('action');
$t->json('snapshot');
$t->timestamps();
});
Schema::create('test_cases', function (Blueprint $t) {
$t->id();
$t->string('reference')->unique();
$t->string('module');
$t->text('procedure');
$t->text('expected');
$t->string('requirement');
$t->string('priority');
$t->softDeletes();
$t->timestamps();
});
Schema::create('test_executions', function (Blueprint $t) {
$t->id();
$t->foreignId('test_case_id')->constrained('test_cases');
$t->foreignId('user_id')->constrained('users');
$t->string('result');
$t->text('actual');
$t->softDeletes();
$t->timestamps();
});
Schema::create('defects', function (Blueprint $t) {
$t->id();
$t->string('reference')->unique();
$t->foreignId('test_case_id')->constrained('test_cases');
$t->foreignId('execution_id')->nullable()->constrained('test_executions');
$t->text('happened');
$t->string('severity');
$t->string('status')->index();
$t->foreignId('assigned_to')->constrained('users');
$t->foreignId('created_by')->constrained('users');
$t->text('fix')->nullable();
$t->timestamp('fixed_at')->nullable();
$t->timestamp('retested_at')->nullable();
$t->string('retest_result')->nullable();
$t->text('notes')->nullable();
$t->softDeletes();
$t->timestamps();
});
Schema::create('defect_history', function (Blueprint $t) {
$t->id();
$t->foreignId('defect_id')->constrained('defects');
$t->foreignId('user_id')->constrained('users');
$t->json('snapshot');
$t->timestamps();
});
Schema::create('sensor_measurements', function (Blueprint $t) {
$t->id();
$t->string('device');
$t->decimal('temperature', 14, 3);
$t->decimal('humidity', 14, 3);
$t->timestamps();
});
Schema::create('activity_logs', function (Blueprint $t) {
$t->id();
$t->foreignId('user_id')->nullable()->constrained('users');
$t->string('action');
$t->string('resource');
$t->timestamps();
});
}
public function down():void {
Schema::dropIfExists('activity_logs');
Schema::dropIfExists('sensor_measurements');
Schema::dropIfExists('defect_history');
Schema::dropIfExists('defects');
Schema::dropIfExists('test_executions');
Schema::dropIfExists('test_cases');
Schema::dropIfExists('inspection_audit_logs');
Schema::dropIfExists('inspection_attachments');
Schema::dropIfExists('inspection_answers');
Schema::dropIfExists('inspection_checklists');
Schema::dropIfExists('inventory_counts');
Schema::dropIfExists('inventory_movements');
Schema::dropIfExists('delivery_confirmations');
Schema::dropIfExists('stock_allocations');
Schema::dropIfExists('shipments');
Schema::dropIfExists('dispatch_loads');
Schema::dropIfExists('order_items');
Schema::dropIfExists('orders');
Schema::dropIfExists('drums');
Schema::dropIfExists('pallets');
Schema::dropIfExists('batches');
Schema::dropIfExists('cargos');
Schema::dropIfExists('products');
Schema::table('users',function(Blueprint $t){$t->dropConstrainedForeignId('store_id');$t->dropColumn(['role','active']);});
Schema::dropIfExists('stores');
}
};
