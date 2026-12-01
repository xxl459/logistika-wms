<?php

namespace Tests\Feature;

use App\Models\User;
use Illuminate\Foundation\Testing\LazilyRefreshDatabase;
use Illuminate\Support\Facades\Hash;
use Tests\TestCase;

class CreateAdminTest extends TestCase
{
    use LazilyRefreshDatabase;

    public function test_command_creates_administrator_with_hashed_password(): void
    {
        $this->artisan('admin:create')->expectsQuestion('Name', 'Team Admin')->expectsQuestion('Email', 'admin@example.com')->expectsQuestion('Password (12+ characters, upper/lowercase and a number)', 'StrongPassword123')->expectsQuestion('Confirm password', 'StrongPassword123')->expectsOutput('Administrator created successfully.')->assertSuccessful();
        $admin = User::where('email', 'admin@example.com')->firstOrFail();
        $this->assertTrue($admin->isAdministrator());
        $this->assertTrue(Hash::check('StrongPassword123', $admin->password));
    }

    public function test_command_rejects_invalid_input(): void
    {
        $this->artisan('admin:create')->expectsQuestion('Name', 'Admin')->expectsQuestion('Email', 'invalid')->expectsQuestion('Password (12+ characters, upper/lowercase and a number)', 'weak')->expectsQuestion('Confirm password', 'weak')->assertFailed();
        $this->assertDatabaseCount('users', 0);
    }

    public function test_command_rejects_duplicate_email(): void
    {
        User::factory()->create(['email' => 'existing@example.com']);
        $this->artisan('admin:create')->expectsQuestion('Name', 'Admin')->expectsQuestion('Email', 'existing@example.com')->expectsQuestion('Password (12+ characters, upper/lowercase and a number)', 'StrongPassword123')->expectsQuestion('Confirm password', 'StrongPassword123')->assertFailed();
        $this->assertDatabaseCount('users', 1);
    }
}
