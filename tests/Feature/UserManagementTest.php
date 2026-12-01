<?php

namespace Tests\Feature;

use App\Models\User;
use Illuminate\Foundation\Testing\LazilyRefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\TestCase;

class UserManagementTest extends TestCase
{
    use LazilyRefreshDatabase;

    private function payload(User $user, array $changes = []): array
    {
        return array_replace(['name' => $user->name, 'email' => $user->email, 'role' => $user->role, 'active' => (int) $user->active], $changes);
    }

    public function test_administrator_can_create_a_user(): void
    {
        $admin = User::factory()->administrator()->create();
        $this->actingAs($admin)->post('/admin/users', ['name' => 'Warehouse Employee', 'email' => 'employee@example.com', 'role' => 'employee', 'active' => 1, 'password' => 'SecurePassword123', 'password_confirmation' => 'SecurePassword123'])->assertSessionHasNoErrors()->assertRedirect();
        $user = User::where('email', 'employee@example.com')->firstOrFail();
        $this->assertSame('employee', $user->role);
        $this->assertTrue(Hash::check('SecurePassword123', $user->password));
    }

    public function test_administrator_can_edit_user_information_and_role(): void
    {
        $admin = User::factory()->administrator()->create();
        $user = User::factory()->create();
        $this->actingAs($admin)->put('/admin/users/'.$user->id, $this->payload($user, ['name' => 'Updated Name', 'email' => 'changed@example.com', 'role' => 'admin']))->assertRedirect('/admin/users/'.$user->id)->assertSessionHasNoErrors();
        $this->assertDatabaseHas('users', ['id' => $user->id, 'name' => 'Updated Name', 'email' => 'changed@example.com', 'role' => 'admin']);
    }

    public function test_administrator_can_deactivate_user_and_revoke_sessions(): void
    {
        $admin = User::factory()->administrator()->create();
        $user = User::factory()->create();
        DB::table('sessions')->insert(['id' => 'employee-session', 'user_id' => $user->id, 'payload' => '', 'last_activity' => time()]);
        $this->actingAs($admin)->put('/admin/users/'.$user->id, $this->payload($user, ['active' => 0]))->assertSessionHasNoErrors()->assertRedirect();
        $this->assertFalse($user->fresh()->active);
        $this->assertModelExists($user);
        $this->assertDatabaseMissing('sessions', ['id' => 'employee-session']);
    }

    public function test_administrator_can_reactivate_user(): void
    {
        $admin = User::factory()->administrator()->create();
        $user = User::factory()->inactive()->create();
        $this->actingAs($admin)->put('/admin/users/'.$user->id, $this->payload($user, ['active' => 1]))->assertSessionHasNoErrors()->assertRedirect();
        $this->assertTrue($user->fresh()->active);
    }

    public function test_administrator_can_reset_password_and_revoke_sessions(): void
    {
        $admin = User::factory()->administrator()->create();
        $user = User::factory()->create();
        DB::table('sessions')->insert(['id' => 'reset-session', 'user_id' => $user->id, 'payload' => '', 'last_activity' => time()]);
        $this->actingAs($admin)->put('/admin/users/'.$user->id, $this->payload($user, ['password' => 'Replacement1234', 'password_confirmation' => 'Replacement1234']))->assertSessionHasNoErrors()->assertRedirect();
        $this->assertTrue(Hash::check('Replacement1234', $user->fresh()->password));
        $this->assertDatabaseMissing('sessions', ['id' => 'reset-session']);
    }

    public function test_current_administrator_cannot_deactivate_self(): void
    {
        $admin = User::factory()->administrator()->create();
        User::factory()->administrator()->create();
        $this->actingAs($admin)->put('/admin/users/'.$admin->id, $this->payload($admin, ['active' => 0]))->assertSessionHasErrors('active');
        $this->assertTrue($admin->fresh()->active);
    }

    public function test_last_administrator_cannot_be_demoted_or_deactivated(): void
    {
        $admin = User::factory()->administrator()->create();
        $this->actingAs($admin)->put('/admin/users/'.$admin->id, $this->payload($admin, ['role' => 'employee', 'active' => 0]))->assertSessionHasErrors();
        $this->assertTrue($admin->fresh()->isAdministrator());
    }

    public function test_last_administrator_cannot_be_demoted(): void
    {
        $admin = User::factory()->administrator()->create();
        $this->actingAs($admin)->put('/admin/users/'.$admin->id, $this->payload($admin, ['role' => 'employee']))->assertSessionHasErrors('role');
        $this->assertSame('admin', $admin->fresh()->role);
    }

    public function test_another_administrator_can_be_deactivated(): void
    {
        $admin = User::factory()->administrator()->create();
        $other = User::factory()->administrator()->create();
        $this->actingAs($admin)->put('/admin/users/'.$other->id, $this->payload($other, ['active' => 0]))->assertSessionHasNoErrors()->assertRedirect();
        $this->assertFalse($other->fresh()->active);
        $this->assertTrue($admin->fresh()->isAdministrator());
    }

    public function test_duplicate_email_is_rejected_on_creation(): void
    {
        $admin = User::factory()->administrator()->create();
        $this->actingAs($admin)->post('/admin/users', ['name' => 'Duplicate', 'email' => strtoupper($admin->email), 'role' => 'employee', 'active' => 1, 'password' => 'SecurePassword123', 'password_confirmation' => 'SecurePassword123'])->assertSessionHasErrors('email');
        $this->assertDatabaseCount('users', 1);
    }

    public function test_duplicate_email_is_rejected_on_update(): void
    {
        $admin = User::factory()->administrator()->create();
        $user = User::factory()->create();
        $this->actingAs($admin)->put('/admin/users/'.$user->id, $this->payload($user, ['email' => $admin->email]))->assertSessionHasErrors('email');
        $this->assertSame($user->email, $user->fresh()->email);
    }

    public function test_user_list_is_paginated_and_searchable(): void
    {
        $admin = User::factory()->administrator()->create(['name' => 'Administrator']);
        User::factory()->count(16)->create();
        $this->actingAs($admin)->get('/admin/users?search=Administrator')->assertOk()->assertViewHas('users', fn ($users) => $users->total() === 1 && $users->perPage() === 15)->assertSee($admin->email);
    }

    public function test_user_list_paginates_all_users(): void
    {
        $admin = User::factory()->administrator()->create();
        User::factory()->count(16)->create();
        $this->actingAs($admin)->get('/admin/users')->assertOk()->assertViewHas('users', fn ($users) => $users->total() === 17 && $users->count() === 15 && $users->hasMorePages());
    }

    public function test_search_can_match_email(): void
    {
        $admin = User::factory()->administrator()->create();
        $user = User::factory()->create(['email' => 'findme@example.com']);
        $this->actingAs($admin)->get('/admin/users?search=findme@')->assertOk()->assertSee($user->email)->assertDontSee($admin->email);
    }

    public static function adminEndpoints(): array
    {
        return [['GET', ''], ['GET', '/create'], ['GET', '/{id}'], ['GET', '/{id}/edit'], ['POST', ''], ['PUT', '/{id}'], ['PATCH', '/{id}']];
    }

    #[DataProvider('adminEndpoints')]
    public function test_employee_cannot_access_administrator_endpoints(string $method, string $suffix): void
    {
        $user = User::factory()->create();
        $this->actingAs($user)->call($method, '/admin/users'.str_replace('{id}', (string) $user->id, $suffix), ['name' => 'Changed'])->assertForbidden();
        $this->assertSame($user->name, $user->fresh()->name);
    }

    public static function userPages(): array
    {
        return [['/create'], ['/{id}'], ['/{id}/edit']];
    }

    #[DataProvider('userPages')]
    public function test_administrator_can_view_user_pages_without_password_hash(string $suffix): void
    {
        $admin = User::factory()->administrator()->create();
        $this->actingAs($admin)->get('/admin/users'.str_replace('{id}', (string) $admin->id, $suffix))->assertOk()->assertDontSee($admin->password);
    }

    public function test_rendered_names_are_escaped(): void
    {
        $admin = User::factory()->administrator()->create();
        $user = User::factory()->create(['name' => '<script>alert(1)</script>']);
        $this->actingAs($admin)->get('/admin/users/'.$user->id)->assertOk()->assertSee($user->name)->assertDontSee($user->name, false);
    }

    public function test_invalid_role_and_weak_password_are_rejected(): void
    {
        $admin = User::factory()->administrator()->create();
        $this->actingAs($admin)->post('/admin/users', ['name' => 'Invalid', 'email' => 'invalid@example.com', 'role' => 'owner', 'active' => 1, 'password' => 'short', 'password_confirmation' => 'different'])->assertSessionHasErrors(['role', 'password']);
        $this->assertDatabaseCount('users', 1);
    }
}
