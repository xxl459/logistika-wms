<?php

namespace Tests\Feature;

use App\Models\User;
use Illuminate\Foundation\Testing\LazilyRefreshDatabase;
use Tests\TestCase;

class SensorTest extends TestCase
{
    use LazilyRefreshDatabase;

    private function payload(): array
    {
        return ['device_id' => 'rpi-01', 'temperature' => 22.5, 'humidity' => 58.2, 'recorded_at' => now()->toIso8601String(), 'source' => 'simulated'];
    }

    public function test_api_authentication_and_storage(): void
    {
        config(['sensors.token' => 'test-private-token']);
        $this->postJson('/api/sensors/measurements', $this->payload())->assertUnauthorized();
        $this->withToken('wrong')->postJson('/api/sensors/measurements', $this->payload())->assertUnauthorized();
        $this->withToken('test-private-token')->postJson('/api/sensors/measurements', $this->payload())->assertCreated()->assertJsonPath('data.source', 'simulated');
        $this->assertDatabaseHas('sensor_measurements', ['device_id' => 'rpi-01', 'temperature' => '22.50', 'humidity' => '58.20', 'source' => 'simulated']);
    }

    public function test_invalid_measurements_rejected(): void
    {
        config(['sensors.token' => 'test-private-token']);
        foreach (['humidity' => 101, 'temperature' => 151, 'source' => 'invented', 'device_id' => 'bad/id', 'recorded_at' => now()->addDay()->toIso8601String()] as $key => $value) {
            $this->withToken('test-private-token')->postJson('/api/sensors/measurements', array_replace($this->payload(), [$key => $value]))->assertUnprocessable()->assertJsonValidationErrors($key);
        }$this->assertDatabaseCount('sensor_measurements', 0);
    }

    public function test_dashboard_and_sensor_pages_show_simulation(): void
    {
        $this->get('/sensors')->assertRedirect('/login');
        $this->actingAs(User::factory()->create());
        $this->get('/sensors')->assertOk()->assertSee('No measurements');
        config(['sensors.token' => 'test-private-token']);
        $this->withToken('test-private-token')->postJson('/api/sensors/measurements', $this->payload())->assertCreated();
        $this->get('/sensors')->assertOk()->assertSee('Simulated')->assertSee('rpi-01');
        $this->get('/dashboard')->assertOk()->assertSee('22.50')->assertSee('Simulated');
    }
}
