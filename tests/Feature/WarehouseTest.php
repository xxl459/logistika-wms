<?php

namespace Tests\Feature;

use App\Models\Batch;
use App\Models\Cargo;
use App\Models\InventoryMovement;
use App\Models\Order;
use App\Models\Product;
use App\Models\Shipment;
use App\Models\StockAllocation;
use App\Models\StorageLocation;
use App\Models\User;
use App\Services\WarehouseService;
use Database\Seeders\WarehouseDemoSeeder;
use Database\Seeders\WarehouseDispatchedDemoSeeder;
use Illuminate\Database\QueryException;
use Illuminate\Foundation\Testing\LazilyRefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Testing\TestResponse;
use Tests\TestCase;

class WarehouseTest extends TestCase
{
    use LazilyRefreshDatabase;

    private function employee(): User
    {
        $user = User::factory()->create();
        $this->actingAs($user);

        return $user;
    }

    private function stock(string $quantity = '15000.000'): Batch
    {
        $product = Product::factory()->create();
        $location = StorageLocation::factory()->create();
        $this->post(route('cargo.store'), ['supplier_name' => 'Supplier', 'arrival_date' => '2026-11-18', 'items' => [['product_id' => $product->id, 'storage_location_id' => $location->id, 'reference' => 'BATCH-1', 'quantity' => $quantity]]])->assertSessionHasNoErrors()->assertRedirect();
        $cargo = Cargo::latest('id')->firstOrFail();
        $this->assertNull($cargo->received_at);
        $this->post(route('cargo.receive', $cargo))->assertSessionHasNoErrors();

        return $cargo->batches()->sole();
    }

    private function order(Batch $batch, string $quantity = '5000.000'): Order
    {
        $this->post(route('orders.store'), ['store_name' => 'Test Store', 'items' => [['product_id' => $batch->product_id, 'quantity' => $quantity]]])->assertSessionHasNoErrors()->assertRedirect();

        return Order::latest('id')->firstOrFail();
    }

    private function reserve(Order $order, Batch $batch, string $quantity): TestResponse
    {
        return $this->post(route('orders.reserve', $order), ['allocations' => [['order_item_id' => $order->items()->sole()->id, 'batch_id' => $batch->id, 'quantity' => $quantity]]]);
    }

    public function test_admin_product_crud_and_search(): void
    {
        $this->actingAs(User::factory()->administrator()->create());
        $this->post(route('products.store'), ['sku' => 'SKU-1', 'name' => 'Product', 'description' => 'Bulk'])->assertSessionHasNoErrors();
        $product = Product::sole();
        $this->get(route('products.index', ['search' => 'SKU-1']))->assertOk()->assertSee('Product');
        $this->get(route('products.show', $product))->assertOk()->assertSee('Bulk');
        $this->get(route('products.edit', $product))->assertOk();
        $this->put(route('products.update', $product), ['sku' => 'SKU-2', 'name' => 'Changed'])->assertSessionHasNoErrors();
        $this->assertDatabaseHas('products', ['id' => $product->id, 'name' => 'Changed']);
        $this->post(route('products.store'), ['sku' => 'SKU-2', 'name' => 'Duplicate'])->assertSessionHasErrors('sku');
        $this->delete(route('products.destroy', $product))->assertRedirect(route('products.index'));
        $this->assertDatabaseMissing('products', ['id' => $product->id]);
    }

    public function test_receiving_increases_stock_once_and_records_actor(): void
    {
        $user = $this->employee();
        $batch = $this->stock('25.125');
        $this->assertSame('25.125', $batch->physical_quantity);
        $this->assertDatabaseHas('inventory_movements', ['type' => 'receiving', 'quantity' => '25.125', 'created_by' => $user->id]);
        $this->post(route('cargo.receive', $batch->cargo))->assertSessionHasErrors('warehouse');
        $this->assertSame('25.125', $batch->fresh()->physical_quantity);
        $this->assertSame(1, InventoryMovement::count());
    }

    public function test_product_with_historical_cargo_cannot_be_deleted(): void
    {
        $this->actingAs(User::factory()->administrator()->create());
        $batch = $this->stock();
        $this->delete(route('products.destroy', $batch->product))->assertSessionHasErrors('product');
        $this->assertDatabaseHas('products', ['id' => $batch->product_id]);
    }

    public function test_product_with_only_order_history_cannot_be_deleted(): void
    {
        $this->actingAs(User::factory()->administrator()->create());
        $product = Product::factory()->create();
        $this->post(route('orders.store'), ['store_name' => 'Store', 'items' => [['product_id' => $product->id, 'quantity' => '1.000']]])->assertSessionHasNoErrors();
        $this->delete(route('products.destroy', $product))->assertSessionHasErrors('product');
    }

    public function test_reservation_keeps_physical_stock_and_requires_complete_picking(): void
    {
        $this->employee();
        $batch = $this->stock();
        $order = $this->order($batch);
        $this->reserve($order, $batch, '2000.000')->assertSessionHasNoErrors();
        $this->post(route('orders.ready', $order))->assertSessionHasErrors('warehouse');
        $this->assertSame('Picking', $order->fresh()->status);
        $this->assertSame('15000.000', $batch->fresh()->physical_quantity);
        $this->reserve($order, $batch, '3000.000')->assertSessionHasNoErrors();
        $this->post(route('orders.ready', $order))->assertSessionHasNoErrors();
        $this->assertSame('Ready', $order->fresh()->status);
    }

    public function test_insufficient_stock_and_double_reservation_are_rejected(): void
    {
        $this->employee();
        $batch = $this->stock('10.000');
        $first = $this->order($batch, '8.000');
        $second = $this->order($batch, '5.000');
        $this->reserve($first, $batch, '8.000')->assertSessionHasNoErrors();
        $this->reserve($first, $batch, '8.000')->assertSessionHasErrors('warehouse');
        $this->reserve($second, $batch, '5.000')->assertSessionHasErrors('warehouse');
        $this->assertSame('8.000', (string) StockAllocation::where('status', 'active')->sum('quantity'));
        $this->assertSame('Pending', $second->fresh()->status);
    }

    public function test_cancellation_releases_reservations_and_blocks_dispatch(): void
    {
        $user = $this->employee();
        $batch = $this->stock();
        $order = $this->order($batch);
        $this->reserve($order, $batch, '5000.000')->assertSessionHasNoErrors();
        $this->post(route('orders.cancel', $order))->assertSessionHasNoErrors();
        $this->assertDatabaseHas('orders', ['id' => $order->id, 'status' => 'Cancelled', 'cancelled_by' => $user->id]);
        $this->assertDatabaseHas('stock_allocations', ['status' => 'released']);
        $this->assertSame('15000.000', app(WarehouseService::class)->totals()['available']);
        $this->post(route('dispatch.store', $order))->assertSessionHasErrors('warehouse');
    }

    public function test_dispatch_is_atomic_and_duplicate_dispatch_is_rejected(): void
    {
        $user = $this->employee();
        $batch = $this->stock();
        $order = $this->order($batch);
        $this->reserve($order, $batch, '5000.000')->assertSessionHasNoErrors();
        $this->post(route('orders.ready', $order))->assertSessionHasNoErrors();
        $this->post(route('dispatch.store', $order))->assertSessionHasNoErrors();
        $this->assertSame('10000.000', $batch->fresh()->physical_quantity);
        $this->assertDatabaseHas('stock_allocations', ['status' => 'fulfilled']);
        $this->assertDatabaseHas('shipments', ['order_id' => $order->id, 'quantity' => '5000.000', 'created_by' => $user->id]);
        $this->post(route('dispatch.store', $order))->assertSessionHasErrors('warehouse');
        $this->assertSame(1, Shipment::count());
        $this->assertSame('10000.000', $batch->fresh()->physical_quantity);
        $this->post(route('orders.cancel', $order))->assertSessionHasErrors('warehouse');
    }

    public function test_bad_allocations_roll_back_the_whole_request(): void
    {
        $this->employee();
        $batch = $this->stock('10.000');
        $order = $this->order($batch, '10.000');
        $item = $order->items()->sole();
        $this->post(route('orders.reserve', $order), ['allocations' => [['order_item_id' => $item->id, 'batch_id' => $batch->id, 'quantity' => '6.000'], ['order_item_id' => $item->id, 'batch_id' => $batch->id, 'quantity' => '6.000']]])->assertSessionHasErrors('warehouse');
        $this->assertDatabaseCount('stock_allocations', 0);
        $this->assertSame('Pending', $order->fresh()->status);
    }

    public function test_negative_and_overprecise_quantities_are_rejected(): void
    {
        $this->employee();
        $batch = $this->stock();
        foreach (['-1.000', '0', '1.0001'] as $quantity) {
            $this->post(route('orders.store'), ['store_name' => 'Store', 'items' => [['product_id' => $batch->product_id, 'quantity' => $quantity]]])->assertSessionHasErrors('items.0.quantity');
        }
        $this->assertDatabaseCount('orders', 0);
    }

    public function test_database_prevents_negative_physical_stock(): void
    {
        $this->employee();
        $batch = $this->stock();
        $this->expectException(QueryException::class);
        DB::table('batches')->where('id', $batch->id)->update(['physical_quantity' => '-0.001']);
    }

    public function test_pending_order_edits_and_validation(): void
    {
        $this->employee();
        $batch = $this->stock();
        $order = $this->order($batch);
        $payload = ['store_name' => 'Changed Store', 'items' => [['product_id' => $batch->product_id, 'quantity' => '123.456']]];
        $this->put(route('orders.update', $order), $payload)->assertSessionHasNoErrors();
        $this->assertSame('123.456', $order->items()->sole()->quantity);
        $this->reserve($order, $batch, '1.000')->assertSessionHasNoErrors();
        $this->put(route('orders.update', $order), $payload)->assertSessionHasErrors('warehouse');
        $this->post(route('orders.store'), ['store_name' => 'Store', 'items' => [['product_id' => 999999, 'quantity' => '1.000']]])->assertSessionHasErrors('items.0.product_id');
    }

    public function test_batch_must_match_product_and_order_item(): void
    {
        $this->employee();
        $batch = $this->stock();
        $other = $this->stock();
        $order = $this->order($batch);
        $this->reserve($order, $other, '1.000')->assertSessionHasErrors('warehouse');
        $foreign = $this->order($batch);
        $this->post(route('orders.reserve', $order), ['allocations' => [['order_item_id' => $foreign->items()->sole()->id, 'batch_id' => $batch->id, 'quantity' => '1.000']]])->assertSessionHasErrors('warehouse');
        $this->assertDatabaseCount('stock_allocations', 0);
    }

    public function test_complete_fifteen_thousand_to_three_thousand_workflow_through_http(): void
    {
        $this->employee();
        $batch = $this->stock();
        $orders = [];
        foreach (['5000.000', '4000.000', '3000.000'] as $index => $quantity) {
            $this->post(route('orders.store'), ['store_name' => 'Store '.($index + 1), 'items' => [['product_id' => $batch->product_id, 'quantity' => $quantity]]])->assertSessionHasNoErrors();
            $order = Order::latest('id')->first();
            $this->reserve($order, $batch, $quantity)->assertSessionHasNoErrors();
            $orders[] = $order;
        }
        $totals = app(WarehouseService::class)->totals();
        $this->assertSame('15000.000', $totals['physical']);
        $this->assertSame('12000.000', $totals['reserved']);
        $this->assertSame('3000.000', $totals['available']);
        $this->get(route('inventory.index'))->assertOk()->assertSee('15,000.000')->assertSee('12,000.000')->assertSee('3,000.000');
        foreach ($orders as $order) {
            $this->post(route('orders.ready', $order))->assertSessionHasNoErrors();
            $this->post(route('dispatch.store', $order))->assertSessionHasNoErrors();
        }
        $totals = app(WarehouseService::class)->totals();
        $this->assertSame('3000.000', $totals['physical']);
        $this->assertSame('0.000', $totals['reserved']);
        $this->assertSame('3000.000', $totals['available']);
        $this->assertSame('12000.000', (string) $totals['dispatched']);
        $this->assertDatabaseCount('shipments', 3);
    }

    public function test_demo_seeders_are_repeatable(): void
    {
        $this->seed(WarehouseDemoSeeder::class);
        $this->seed(WarehouseDemoSeeder::class);
        $totals = app(WarehouseService::class)->totals();
        $this->assertSame('15000.000', $totals['physical']);
        $this->assertSame('12000.000', $totals['reserved']);
        $this->assertDatabaseHas('cargo', ['pallet_count' => 30, 'drum_count' => 60]);
        $this->seed(WarehouseDispatchedDemoSeeder::class);
        $this->seed(WarehouseDispatchedDemoSeeder::class);
        $this->assertSame('3000.000', app(WarehouseService::class)->totals()['physical']);
        $this->assertDatabaseCount('shipments', 3);
    }

    public function test_warehouse_pages_render_and_search_filters_work(): void
    {
        $this->actingAs(User::factory()->administrator()->create());
        $batch = $this->stock();
        $order = $this->order($batch);
        foreach (['products.index', 'products.create', 'cargo.index', 'cargo.create', 'orders.index', 'orders.create', 'inventory.index', 'picking.index', 'dispatch.index', 'dashboard'] as $route) {
            $this->get(route($route))->assertOk();
        }
        $this->get(route('cargo.show', $batch->cargo))->assertOk();
        $this->get(route('orders.show', $order))->assertOk();
        $this->get(route('orders.edit', $order))->assertOk();
        $this->get(route('inventory.index', ['product_id' => $batch->product_id, 'storage_location_id' => $batch->storage_location_id, 'search' => 'BATCH-1']))->assertOk()->assertSee('BATCH-1');
        $this->get(route('orders.index', ['status' => 'Pending', 'search' => 'Test Store']))->assertOk()->assertSee($order->reference);
    }

    public function test_multiple_products_and_batches_can_be_received_picked_and_dispatched(): void
    {
        $this->employee();
        $first = Product::factory()->create();
        $second = Product::factory()->create();
        $location = StorageLocation::factory()->create();
        $this->post(route('cargo.store'), ['supplier_name' => 'Multi Supplier', 'arrival_date' => '2026-11-18', 'items' => [
            ['product_id' => $first->id, 'storage_location_id' => $location->id, 'reference' => 'A', 'quantity' => '1.111'],
            ['product_id' => $first->id, 'storage_location_id' => $location->id, 'reference' => 'B', 'quantity' => '2.222'],
            ['product_id' => $second->id, 'storage_location_id' => $location->id, 'reference' => 'C', 'quantity' => '3.333'],
        ]])->assertSessionHasNoErrors();
        $cargo = Cargo::sole();
        $this->post(route('cargo.receive', $cargo))->assertSessionHasNoErrors();
        $this->post(route('orders.store'), ['store_name' => 'Multi Store', 'items' => [
            ['product_id' => $first->id, 'quantity' => '3.333'], ['product_id' => $second->id, 'quantity' => '3.333'],
        ]])->assertSessionHasNoErrors();
        $order = Order::sole();
        $rows = [];
        foreach ($cargo->batches as $batch) {
            $rows[] = ['order_item_id' => $order->items->firstWhere('product_id', $batch->product_id)->id, 'batch_id' => $batch->id, 'quantity' => $batch->received_quantity];
        }
        $this->post(route('orders.reserve', $order), ['allocations' => $rows])->assertSessionHasNoErrors();
        $this->post(route('orders.ready', $order))->assertSessionHasNoErrors();
        $this->get(route('dispatch.index'))->assertOk()->assertSee($order->reference);
        $this->get(route('orders.show', $order))->assertOk()->assertSee('Ready');
        $this->post(route('dispatch.store', $order))->assertSessionHasNoErrors();
        $this->assertSame('0.000', app(WarehouseService::class)->totals()['physical']);
        $this->assertDatabaseHas('shipments', ['quantity' => '6.666']);
    }

    public function test_dispatch_failure_rolls_back_previous_deductions_and_movements(): void
    {
        $this->employee();
        $first = $this->stock('10.000');
        $second = $this->stock('10.000');
        $this->post(route('orders.store'), ['store_name' => 'Rollback Store', 'items' => [
            ['product_id' => $first->product_id, 'quantity' => '5.000'], ['product_id' => $second->product_id, 'quantity' => '5.000'],
        ]])->assertSessionHasNoErrors();
        $order = Order::sole();
        foreach ([$first, $second] as $batch) {
            $this->post(route('orders.reserve', $order), ['allocations' => [
                ['order_item_id' => $order->items->firstWhere('product_id', $batch->product_id)->id, 'batch_id' => $batch->id, 'quantity' => '5.000'],
            ]])->assertSessionHasNoErrors();
        }
        $this->post(route('orders.ready', $order))->assertSessionHasNoErrors();
        DB::table('batches')->where('id', $second->id)->update(['physical_quantity' => '1.000']);
        $this->post(route('dispatch.store', $order))->assertSessionHasErrors('warehouse');
        $this->assertSame('10.000', $first->fresh()->physical_quantity);
        $this->assertSame('Ready', $order->fresh()->status);
        $this->assertSame(2, StockAllocation::where('status', 'active')->count());
        $this->assertDatabaseCount('shipments', 0);
        $this->assertSame(0, InventoryMovement::where('type', 'dispatch')->count());
    }

    public function test_authentication_and_admin_boundaries(): void
    {
        foreach (['products', 'cargo', 'inventory', 'orders', 'picking', 'dispatch'] as $path) {
            $this->get('/'.$path)->assertRedirect(route('login'));
        }
        $this->employee();
        $this->post(route('products.store'), ['sku' => 'X', 'name' => 'X'])->assertForbidden();
        $this->post(route('locations.store'), ['name' => 'Unauthorized'])->assertForbidden();
        $this->patch('/inventory/1', ['physical_quantity' => 999])->assertNotFound();
    }
}
