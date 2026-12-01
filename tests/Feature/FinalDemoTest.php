<?php

namespace Tests\Feature;

use App\Models\Cargo;
use App\Models\Order;
use App\Models\RecordQrCode;
use App\Models\Shipment;
use App\Models\User;
use App\Services\WarehouseService;
use Database\Seeders\WarehouseDemoSeeder;
use Illuminate\Foundation\Testing\LazilyRefreshDatabase;
use Tests\TestCase;

class FinalDemoTest extends TestCase
{
    use LazilyRefreshDatabase;

    public function test_full_warehouse_inspections_qr_and_sensors_demo(): void
    {
        $this->actingAs(User::factory()->create());
        $this->seed(WarehouseDemoSeeder::class);
        $cargo = Cargo::sole();
        $inspect = function (string $type, int $id): void {
            $this->post(route('inspections.store', $type), ['record_id' => $id, 'signature_name' => 'Demo Operator', 'action' => 'submit', 'answers' => array_fill(0, count(config('inspections.'.$type)), ['answer' => 'Yes', 'remarks' => 'Demonstration verified'])])->assertSessionHasNoErrors();
        };
        $inspect('receiving', $cargo->id);
        $this->assertSame('15000.000', app(WarehouseService::class)->totals()['physical']);
        $this->get(route('qr.show', ['cargo', $cargo->id]))->assertOk();
        $this->assertSame('12000.000', app(WarehouseService::class)->totals()['reserved']);
        $this->assertSame('3000.000', app(WarehouseService::class)->totals()['available']);
        foreach (Order::all() as $order) {
            $this->post(route('orders.ready', $order))->assertSessionHasNoErrors();
            $this->post(route('dispatch.store', $order))->assertSessionHasNoErrors();
            $shipment = $order->fresh()->shipment;
            $this->assertFalse($shipment->departureApproved());
            $inspect('pre-departure', $shipment->id);
            $this->assertTrue($shipment->departureApproved());
            $this->post(route('dispatch.store', $order))->assertSessionHasErrors('warehouse');
            foreach (['orders' => $order->id, 'shipments' => $shipment->id] as $type => $id) {
                $this->get(route('qr.show', [$type, $id]))->assertOk();
            }
        }
        foreach (RecordQrCode::all() as $code) {
            $this->get(route('qr.image', $code))->assertOk();
            $this->get(route('qr.lookup', $code->token))->assertRedirect();
        }
        $this->assertSame('3000.000', app(WarehouseService::class)->totals()['physical']);
        $this->assertSame('0.000', app(WarehouseService::class)->totals()['reserved']);
        $this->assertSame('12000.000', (string) Shipment::sum('quantity'));
        config(['sensors.token' => 'demo-test-token']);
        $this->withToken('demo-test-token')->postJson('/api/sensors/measurements', ['device_id' => 'rpi-demo', 'temperature' => 22.5, 'humidity' => 58.2, 'recorded_at' => now()->toIso8601String(), 'source' => 'simulated'])->assertCreated();
        $this->get('/dashboard')->assertOk()->assertSee('Simulated')->assertSee('3,000.000');
        $this->get('/sensors')->assertOk()->assertSee('rpi-demo');
        $this->assertDatabaseCount('sensor_measurements',1);
        $this->assertDatabaseCount('inspections',4);
    }
}
