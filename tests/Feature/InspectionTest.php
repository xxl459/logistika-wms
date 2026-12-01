<?php

namespace Tests\Feature;

use App\Models\Cargo;
use App\Models\Inspection;
use App\Models\Shipment;
use App\Models\User;
use App\Services\WarehouseService;
use Database\Seeders\WarehouseDispatchedDemoSeeder;
use Illuminate\Foundation\Testing\LazilyRefreshDatabase;
use Tests\TestCase;

class InspectionTest extends TestCase
{
    use LazilyRefreshDatabase;

    private function setupRecords(): User
    {
        $user = User::factory()->create();
        $this->actingAs($user);
        $this->seed(WarehouseDispatchedDemoSeeder::class);

        return $user;
    }

    private function payload(string $type = 'receiving'): array
    {
        return ['record_id' => $type === 'receiving' ? Cargo::sole()->id : Shipment::first()->id, 'signature_name' => 'Demo Inspector', 'action' => 'submit', 'answers' => array_fill(0, count(config('inspections.'.$type)), ['answer' => 'Yes', 'remarks' => ''])];
    }

    public function test_receiving_draft_crud_final_submission_and_audit(): void
    {
        $this->setupRecords();
        $payload = $this->payload();
        $payload['action'] = 'draft';
        $this->post(route('inspections.store', 'receiving'), $payload)->assertSessionHasNoErrors();
        $inspection = Inspection::sole();
        $this->get(route('inspections.index'))->assertOk();
        $this->get(route('inspections.create', 'receiving'))->assertOk();
        $this->get(route('inspections.edit', $inspection))->assertOk();
        $this->put(route('inspections.update', $inspection), $this->payload())->assertSessionHasNoErrors();
        $this->assertSame('Approved', $inspection->fresh()->status);
        $this->assertSame(2, $inspection->revisions()->count());
        $this->get(route('inspections.show', $inspection))->assertOk()->assertSee('Demo Inspector');
        $this->put(route('inspections.update', $inspection), $payload)->assertForbidden();
        $this->delete(route('inspections.destroy', $inspection))->assertForbidden();
        $this->actingAs(User::factory()->administrator()->create())->delete(route('inspections.destroy', $inspection))->assertRedirect();
        $this->assertSoftDeleted($inspection);
        $this->assertSame(3, $inspection->revisions()->count());
    }

    public function test_ownership_and_draft_deletion(): void
    {
        $this->setupRecords();
        $payload = $this->payload();
        $payload['action'] = 'draft';
        $this->post(route('inspections.store', 'receiving'), $payload);
        $inspection = Inspection::sole();
        $this->actingAs(User::factory()->create())->get(route('inspections.show', $inspection))->assertForbidden();
        $this->put(route('inspections.update', $inspection), $payload)->assertForbidden();
        $this->delete(route('inspections.destroy', $inspection))->assertForbidden();
        $this->actingAs($inspection->inspector)->delete(route('inspections.destroy', $inspection))->assertRedirect();
        $this->assertSoftDeleted($inspection);
    }

    public function test_failed_departure_blocks_approval_and_never_changes_stock(): void
    {
        $this->setupRecords();
        $payload = $this->payload('pre-departure');
        $shipment = Shipment::first();
        $this->assertFalse($shipment->departureApproved());
        $payload['answers'][0]['answer'] = 'No';
        $this->post(route('inspections.store', 'pre-departure'), $payload)->assertSessionHasErrors();
        $payload['answers'][0]['remarks'] = 'Labels damaged';
        $this->post(route('inspections.store', 'pre-departure'), $payload)->assertSessionHasNoErrors();
        $this->assertSame('Failed', Inspection::sole()->status);
        $this->assertFalse($shipment->departureApproved());
        $this->assertSame('3000.000', app(WarehouseService::class)->totals()['physical']);
        $this->post(route('dispatch.store', $shipment->order_id))->assertSessionHasErrors('warehouse');
    }

    public function test_complete_answers_and_signature_required(): void
    {
        $this->setupRecords();
        $payload = $this->payload();
        $payload['signature_name'] = '';
        $this->post(route('inspections.store', 'receiving'), $payload)->assertSessionHasErrors('signature_name');
        $payload = $this->payload();
        $payload['answers'][0]['answer'] = null;
        $this->post(route('inspections.store', 'receiving'), $payload)->assertSessionHasErrors();
        $this->assertDatabaseCount('inspections', 0);
    }

    public function test_approved_departure_and_receiving_are_distinct(): void
    {
        $this->setupRecords();
        $this->post(route('inspections.store', 'receiving'), $this->payload())->assertSessionHasNoErrors();
        $this->assertFalse(Shipment::first()->departureApproved());
        $this->get(route('inspections.create', 'pre-departure'))->assertOk();
        $this->post(route('inspections.store','pre-departure'), $this->payload('pre-departure'))->assertSessionHasNoErrors();
        $this->assertTrue(Shipment::first()->departureApproved());
    }
}
