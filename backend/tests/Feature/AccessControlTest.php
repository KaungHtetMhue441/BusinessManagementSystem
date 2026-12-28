<?php

namespace Tests\Feature;

use App\Enums\Role;
use App\Enums\UserStatus;
use App\Models\User;
use App\Services\UserAccessService;
use Database\Seeders\RoleSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Validation\ValidationException;
use Tests\TestCase;

class AccessControlTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();

        $this->seed(RoleSeeder::class);
    }

    public function test_guests_cannot_reach_protected_routes(): void
    {
        $user = User::factory()->create();

        $this->getJson('/api/v1/auth/me')->assertUnauthorized();
        $this->postJson('/api/v1/auth/logout')->assertUnauthorized();
        $this->getJson('/api/v1/users')->assertUnauthorized();
        $this->putJson("/api/v1/users/{$user->id}/roles", ['roles' => []])->assertUnauthorized();
        $this->patchJson("/api/v1/users/{$user->id}/status", ['status' => 'inactive'])->assertUnauthorized();
    }

    public function test_users_without_permission_are_forbidden(): void
    {
        $cashier = $this->userWith(Role::Cashier);
        $other = $this->userWith(Role::Staff);

        $this->actingAs($cashier)->getJson('/api/v1/users')->assertForbidden();
        $this->actingAs($cashier)->putJson("/api/v1/users/{$other->id}/roles", ['roles' => []])->assertForbidden();
        $this->actingAs($cashier)->patchJson("/api/v1/users/{$other->id}/status", ['status' => 'inactive'])->assertForbidden();
    }

    public function test_an_admin_can_manage_lower_users(): void
    {
        $admin = $this->userWith(Role::Admin);
        $staff = $this->userWith(Role::Staff);

        $this->actingAs($admin)->getJson('/api/v1/users')->assertOk()->assertJsonMissingPath('data.0.password');
        $this->actingAs($admin)->putJson("/api/v1/users/{$staff->id}/roles", ['roles' => ['CASHIER']])
            ->assertOk()->assertJsonPath('data.roles', ['CASHIER']);
        $this->actingAs($admin)->patchJson("/api/v1/users/{$staff->id}/status", ['status' => 'suspended'])
            ->assertOk()->assertJsonPath('data.status', 'suspended');
        $this->assertDatabaseHas('audit_logs', ['user_id' => $admin->id, 'action' => 'user.roles_updated', 'auditable_id' => $staff->id]);
    }

    public function test_privileges_cannot_be_escalated(): void
    {
        $admin = $this->userWith(Role::Admin);
        $superAdmin = $this->userWith(Role::SuperAdmin);
        $staff = $this->userWith(Role::Staff);

        $this->actingAs($admin)->putJson("/api/v1/users/{$staff->id}/roles", ['roles' => ['SUPER_ADMIN']])->assertForbidden();
        $this->actingAs($admin)->putJson("/api/v1/users/{$admin->id}/roles", ['roles' => ['ADMIN', 'CASHIER']])->assertForbidden();
        $this->actingAs($admin)->putJson("/api/v1/users/{$superAdmin->id}/roles", ['roles' => ['STAFF']])->assertForbidden();
        $this->actingAs($admin)->patchJson("/api/v1/users/{$superAdmin->id}/status", ['status' => 'inactive'])->assertForbidden();
        $this->actingAs($admin)->putJson("/api/v1/users/{$staff->id}/roles", ['roles' => ['ROOT']])->assertUnprocessable();

        $this->assertTrue($superAdmin->refresh()->hasRole(Role::SuperAdmin->value));
        $this->assertSame(['STAFF'], $staff->refresh()->getRoleNames()->all());
    }

    public function test_a_delegated_role_manager_cannot_grant_or_touch_more_than_they_hold(): void
    {
        $staff = $this->userWith(Role::Staff);
        $staff->givePermissionTo('users.assign_roles');
        $other = User::factory()->create();
        $admin = $this->userWith(Role::Admin);

        $this->actingAs($staff)->putJson("/api/v1/users/{$other->id}/roles", ['roles' => ['ADMIN']])->assertForbidden();
        $this->actingAs($staff)->putJson("/api/v1/users/{$admin->id}/roles", ['roles' => []])->assertForbidden();
        $this->actingAs($staff)->putJson("/api/v1/users/{$other->id}/roles", ['roles' => ['STAFF']])->assertOk();
    }

    public function test_the_last_active_super_admin_is_protected(): void
    {
        $first = $this->userWith(Role::SuperAdmin);
        $second = $this->userWith(Role::SuperAdmin);
        $service = app(UserAccessService::class);

        $service->changeStatus($first, $second, UserStatus::Inactive);
        $this->actingAs($first)->patchJson("/api/v1/users/{$first->id}/status", ['status' => 'inactive'])->assertForbidden();

        $this->expectException(ValidationException::class);

        $service->ensureNotLastSuperAdmin($first);
    }

    private function userWith(Role $role): User
    {
        return User::factory()->create()->assignRole($role->value);
    }
}
