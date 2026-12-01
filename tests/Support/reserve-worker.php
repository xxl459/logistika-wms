<?php

use App\Models\Order;
use App\Models\User;
use App\Services\WarehouseService;
use Illuminate\Contracts\Console\Kernel;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

require __DIR__.'/../../vendor/autoload.php';
$app = require __DIR__.'/../../bootstrap/app.php';
$app->make(Kernel::class)->bootstrap();
$connection = json_decode(getenv('WAREHOUSE_TEST_CONNECTION'), true, flags: JSON_THROW_ON_ERROR);
if ($connection['driver'] !== 'mariadb' || ! str_ends_with($connection['database'], '_test')) {
    throw new RuntimeException('Concurrency workers require a dedicated MariaDB test database.');
}
config(['database.default' => 'wms_testing', 'database.connections.wms_testing' => $connection]);
DB::purge('wms_testing');
DB::listen(function ($query): void {
    if (str_contains($query->sql, 'from `order_items`') && DB::transactionLevel() > 0) {
        fwrite(STDOUT, "SNAPSHOT_READY\n");
    }
});
try {
    app(WarehouseService::class)->reserve(Order::findOrFail($argv[1]), [
        ['order_item_id' => (int) $argv[2], 'batch_id' => (int) $argv[3], 'quantity' => '8.000'],
    ], User::findOrFail($argv[4]));
    fwrite(STDOUT, "RESERVED\n");
} catch (ValidationException $exception) {
    fwrite(STDOUT, "REJECTED\n");
}
