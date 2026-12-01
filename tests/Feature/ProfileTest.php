<?php

namespace Tests\Feature;

use App\Models\User;
use Illuminate\Foundation\Testing\LazilyRefreshDatabase;
use Illuminate\Support\Facades\Hash;
use Tests\TestCase;

class ProfileTest extends TestCase
{
    use LazilyRefreshDatabase;

    public function test_employee_can_view_own_profile(): void
    {
        $user = User::factory()->create();
        $this->actingAs($user)->get('/profile')->assertOk()->assertSee($user->email)->assertDontSee($user->password);
    }

    public function test_profile_update_changes_name_without_escalating_privileges(): void
    {
        $user = User::factory()->create();
        $this->actingAs($user)->patch('/profile', ['name' => 'New Name', 'role' => 'admin', 'email' => 'changed@example.com', 'active' => 0])->assertSessionHasNoErrors()->assertRedirect();
        $this->assertSame('New Name', $user->fresh()->name);
        $this->assertSame('employee', $user->fresh()->role);
        $this->assertSame($user->email, $user->fresh()->email);
        $this->assertTrue($user->fresh()->active);
    }

    public function test_password_change_requires_current_password(): void
    {
        $user = User::factory()->create();
        $this->actingAs($user)->put('/profile/password', ['current_password' => 'incorrect', 'password' => 'NewPassword1234', 'password_confirmation' => 'NewPassword1234'])->assertSessionHasErrors('current_password');
        $this->assertTrue(Hash::check('password', $user->fresh()->password));
    }

    public function test_user_can_change_own_password(): void
    {
        $user = User::factory()->create();
        $this->actingAs($user)->put('/profile/password', ['current_password' => 'password', 'password' => 'NewPassword1234', 'password_confirmation' => 'NewPassword1234'])->assertSessionHasNoErrors()->assertRedirect();
        $this->assertTrue(Hash::check('NewPassword1234', $user->fresh()->password));
        $this->assertAuthenticatedAs($user);
    }

    public function test_password_confirmation_is_required(): void
    {
        $user = User::factory()->create();
        $this->actingAs($user)->put('/profile/password', ['current_password' => 'password', 'password' => 'NewPassword1234', 'password_confirmation' => 'Mismatch123456'])->assertSessionHasErrors('password');
        $this->assertTrue(Hash::check('password', $user->fresh()->password));
    }
}
