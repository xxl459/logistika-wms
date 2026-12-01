<?php

namespace Tests\Feature;

use App\Models\Cargo;
use App\Models\Order;
use App\Models\RecordQrCode;
use App\Models\Shipment;
use App\Models\User;
use App\Services\WarehouseService;
use Database\Seeders\WarehouseDispatchedDemoSeeder;
use Illuminate\Foundation\Testing\LazilyRefreshDatabase;
use Tests\TestCase;

class QrTest extends TestCase
{
    use LazilyRefreshDatabase;

    public function test_generation_download_lookup_and_stable_identifiers(): void
    {
        $this->actingAs(User::factory()->create());
        $this->seed(WarehouseDispatchedDemoSeeder::class);
        foreach (['cargo' => Cargo::first(), 'orders' => Order::first(), 'shipments' => Shipment::first()] as $type => $record) {
            $this->get(route('qr.show', [$type, $record->id]))->assertOk();
            $code = RecordQrCode::where('record_type', $type)->sole();
            $this->get(route('qr.show', [$type, $record->id]))->assertOk();
            $this->get(route('qr.image', ['code' => $code, 'download' => 1]))->assertOk()->assertHeader('Content-Type', 'image/svg+xml')->assertSee('<svg', false);
            $this->get(route('qr.lookup', $code->token))->assertRedirect(route($type === 'shipments' ? 'orders.show' : $type.'.show', $type === 'shipments' ? $record->order_id : $record->id));
            $this->post(route('qr.resolve'), ['code' => route('qr.lookup', $code->token)])->assertRedirect();
        }$this->assertDatabaseCount('record_qr_codes', 3);
        $this->assertSame('3000.000', app(WarehouseService::class)->totals()['physical']);
    }

    public function test_invalid_identifiers_external_urls_and_authentication(): void
    {
        $this->get('/scan')->assertRedirect('/login');
        $this->get('/q/invalid')->assertRedirect('/login');
        $this->actingAs(User::factory()->create());
        $this->get('/scan')->assertOk();
        $this->get('/q/invalid')->assertNotFound();
        $this->post('/scan', ['code' => 'https://evil.example/q/123'])->assertSessionHasErrors('code');
        $this->get('/qr/users/1')->assertNotFound();
    }
}
