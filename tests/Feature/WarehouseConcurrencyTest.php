<?php

namespace Tests\Feature;

use App\Models\Batch;
use App\Models\Order;
use App\Models\Product;
use App\Models\StockAllocation;
use App\Models\StorageLocation;
use App\Models\User;
use App\Services\WarehouseService;
use Illuminate\Foundation\Testing\DatabaseMigrations;
use Illuminate\Support\Facades\DB;
use Symfony\Component\Process\Process;
use Tests\TestCase;

class WarehouseConcurrencyTest extends TestCase
{
    use DatabaseMigrations;

    public function test_waiting_reservation_reads_current_allocations_after_batch_lock(): void
    {
        $user = User::factory()->create();
        $product = Product::factory()->create();
        $location = StorageLocation::factory()->create();
        $service = app(WarehouseService::class);
        $cargo = $service->registerCargo(['supplier_name' => 'Concurrency Supplier', 'arrival_date' => '2026-11-18', 'items' => [
            ['product_id' => $product->id, 'storage_location_id' => $location->id, 'reference' => 'CONCURRENT', 'quantity' => '10.000'],
        ]], $user);
        $service->receive($cargo, $user);
        $batch = $cargo->batches()->sole();
        $payload = ['store_name' => 'Concurrency Store', 'items' => [['product_id' => $product->id, 'quantity' => '8.000']]];
        $first = $service->saveOrder($payload, $user);
        $second = $service->saveOrder($payload, $user);
        $worker = new Process([PHP_BINARY, base_path('tests/Support/reserve-worker.php'), (string) $second->id, (string) $second->items()->sole()->id, (string) $batch->id, (string) $user->id], base_path(), [
            'APP_ENV' => 'testing', 'DB_CONNECTION' => 'wms_testing',
            'WAREHOUSE_TEST_CONNECTION' => json_encode(config('database.connections.wms_testing'), JSON_THROW_ON_ERROR),
            'PHPRC' => getenv('PHPRC'),
        ]);
        $worker->setTimeout(15);
        DB::beginTransaction();
        try {
            Batch::whereKey($batch->id)->lockForUpdate()->firstOrFail();
            $worker->start();
            $this->assertTrue($worker->waitUntil(fn ($type, $output) => str_contains($output, 'SNAPSHOT_READY')), $worker->getErrorOutput());
            $service->reserve($first, [['order_item_id' => $first->items()->sole()->id, 'batch_id' => $batch->id, 'quantity' => '8.000']], $user);
            DB::commit();
            $worker->wait();
            $this->assertSame(0, $worker->getExitCode(), $worker->getErrorOutput());
            $this->assertStringContainsString('REJECTED', $worker->getOutput());
            $this->assertSame('8.000', (string) StockAllocation::where('status', 'active')->sum('quantity'));
            $this->assertSame('Pending', Order::findOrFail($second->id)->status);
            $this->assertSame('10.000', $batch->fresh()->physical_quantity);
        } finally {
            if (DB::transactionLevel() > 0) {
                DB::rollBack();
            }
            if ($worker->isRunning()) {
                $worker->stop();
            }
        }
    }
}
