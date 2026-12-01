<?php

namespace Database\Seeders;

use App\Models\Order;
use App\Models\User;
use App\Services\WarehouseService;
use Illuminate\Database\Seeder;

class WarehouseDispatchedDemoSeeder extends Seeder
{
    public function run(): void
    {
        $this->call(WarehouseDemoSeeder::class);
        $actor = User::where('active', true)->orderBy('id')->firstOrFail();
        $service = app(WarehouseService::class);
        foreach ([1, 2, 3] as $store) {
            $order = Order::where('reference', '00000000-0000-4000-8000-00000000000'.$store)->firstOrFail();
            if ($order->status === 'Picking') {
                $service->ready($order, $actor);
            } if ($order->fresh()->status === 'Ready') {
                $service->dispatch($order, $actor);
            }
        }
    }
}
