<?php

namespace Tests\Feature;

use App\Enums\Role;
use App\Enums\UserStatus;
use App\Models\User;
use App\Services\UserAccessService;
use Database\Seeders\RoleSeeder;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class HardeningTest extends TestCase
{
    use RefreshDatabase;

    public function test_api_requests_without_a_json_accept_header_get_401(): void
    {
        $this->get('/api/v1/auth/me')->assertUnauthorized();
    }

    public function test_one_address_cannot_try_many_accounts(): void
    {
        for ($attempt = 0; $attempt < 20; $attempt++) {
            $this->withHeader('Origin', 'http://localhost:3001')
                ->postJson('/api/v1/auth/login', ['email' => "user{$attempt}@example.com", 'password' => 'wrong'])
                ->assertUnprocessable();
        }

        $this->postJson('/api/v1/auth/login', ['email' => 'another@example.com', 'password' => 'wrong'])
            ->assertTooManyRequests();
    }

    public function test_access_changes_recheck_the_actor_permission(): void
    {
        $this->seed(RoleSeeder::class);
        $actor = User::factory()->create()->assignRole(Role::Cashier->value);
        $target = User::factory()->create();

        $this->expectException(AuthorizationException::class);

        app(UserAccessService::class)->changeStatus($actor, $target, UserStatus::Inactive);
    }

    public function test_no_account_is_created_when_roles_are_not_seeded(): void
    {
        $this->artisan('app:create-super-admin')
            ->assertFailed();

        $this->assertDatabaseCount('users', 0);
    }

    public function test_the_super_admin_command_creates_a_super_admin(): void
    {
        $this->seed(RoleSeeder::class);

        $this->artisan('app:create-super-admin')
            ->expectsQuestion('Name', 'Owner')
            ->expectsQuestion('Email', 'owner@example.com')
            ->expectsQuestion('Password (at least 12 characters)', 'a-long-password')
            ->expectsQuestion('Confirm password', 'a-long-password')
            ->assertSuccessful();

        $this->assertTrue(User::sole()->hasRole(Role::SuperAdmin->value));
    }
}
