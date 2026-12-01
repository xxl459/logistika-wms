<?php

namespace Database\Seeders;

use App\Models\Cargo;
use App\Models\Order;
use App\Models\RecordQrCode;
use App\Models\SensorMeasurement;
use App\Models\Shipment;
use Illuminate\Database\Seeder;
use Illuminate\Support\Str;

/** Prepares demo records without signing safety inspections on behalf of a user. */
class FinalDemoSeeder extends Seeder
{
    public function run(): void
    {
        $this->call(WarehouseDemoSeeder::class);
        foreach (['cargo' => Cargo::class, 'orders' => Order::class, 'shipments' => Shipment::class] as $type => $model) {
            foreach ($model::all() as $record) {
                RecordQrCode::firstOrCreate(['record_type' => $type, 'record_id' => $record->id], ['token' => (string) Str::uuid()]);
            }
        }
        SensorMeasurement::firstOrCreate(['device_id' => 'rpi-demo', 'source' => 'simulated'], ['temperature' => 22.5, 'humidity' => 58.2, 'recorded_at' => now()]);
    }
}
