<?php

namespace Tests\Feature;

use App\Enums\Role;
use App\Models\User;
use Database\Seeders\RoleSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Hash;
use Spatie\Permission\Models\Role as RoleModel;
use Tests\TestCase;

class UserAndRoleManagementTest extends TestCase
{
    use RefreshDatabase;

    private const PASSWORD = 'a-long-new-password';

    protected function setUp(): void
    {
        parent::setUp();

        $this->seed(RoleSeeder::class);
    }

    public function test_an_admin_can_create_edit_and_reset_a_user(): void
    {
        $admin = $this->userWith(Role::Admin);

        $id = $this->actingAs($admin)->postJson('/api/v1/users', $this->newUser(['CASHIER']))
            ->assertCreated()->assertJsonPath('data.roles', ['CASHIER'])->assertJsonPath('data.status', 'active')
            ->assertJsonMissingPath('data.password')->json('data.id');
        $this->actingAs($admin)->putJson("/api/v1/users/{$id}", ['name' => 'Renamed', 'email' => 'new@example.com'])->assertOk();
        $this->actingAs($admin)->putJson("/api/v1/users/{$id}/password", [
            'password' => 'another-long-password', 'password_confirmation' => 'another-long-password',
        ])->assertNoContent();
        $this->actingAs($admin)->getJson('/api/v1/users?search=Renam')->assertOk()->assertJsonCount(1, 'data');

        $this->assertTrue(Hash::check('another-long-password', User::findOrFail($id)->password));
        $this->assertDatabaseHas('audit_logs', ['action' => 'user.password_reset', 'auditable_id' => $id, 'new_values' => null]);
    }

    public function test_user_input_is_validated(): void
    {
        $admin = $this->userWith(Role::Admin);

        $this->actingAs($admin)->postJson('/api/v1/users', [
            'name' => '', 'email' => $admin->email, 'password' => 'short', 'password_confirmation' => 'other', 'roles' => ['ROOT'],
        ])->assertJsonValidationErrors(['name', 'email', 'password', 'roles.0']);
    }

    public function test_an_admin_cannot_create_or_take_over_a_super_admin(): void
    {
        $admin = $this->userWith(Role::Admin);
        $owner = $this->userWith(Role::SuperAdmin);
        $password = ['password' => self::PASSWORD, 'password_confirmation' => self::PASSWORD];

        $this->actingAs($admin)->postJson('/api/v1/users', $this->newUser(['SUPER_ADMIN']))->assertForbidden();
        $this->actingAs($admin)->putJson("/api/v1/users/{$owner->id}", ['name' => 'x', 'email' => 'x@example.com'])->assertForbidden();
        $this->actingAs($admin)->putJson("/api/v1/users/{$owner->id}/password", $password)->assertForbidden();
        $this->actingAs($admin)->putJson("/api/v1/users/{$admin->id}/password", $password)->assertForbidden();

        $this->assertDatabaseCount('users', 2);
    }

    public function test_creating_with_roles_needs_the_assign_permission(): void
    {
        $staff = $this->userWith(Role::Staff);
        $staff->givePermissionTo('users.create');

        $this->actingAs($staff)->postJson('/api/v1/users', $this->newUser(['STAFF']))->assertForbidden();
        $this->actingAs($staff)->postJson('/api/v1/users', $this->newUser([]))->assertCreated();
    }

    public function test_a_super_admin_can_manage_custom_roles(): void
    {
        $owner = $this->userWith(Role::SuperAdmin);

        $id = $this->actingAs($owner)->postJson('/api/v1/roles', ['name' => 'WAITER', 'permissions' => ['orders.view']])
            ->assertCreated()->assertJsonPath('data.is_system', false)->json('data.id');
        $this->actingAs($owner)->putJson("/api/v1/roles/{$id}", ['permissions' => ['orders.view', 'orders.create']])->assertOk();
        $waiter = User::factory()->create();
        $this->actingAs($owner)->putJson("/api/v1/users/{$waiter->id}/roles", ['roles' => ['WAITER']])->assertOk();
        $this->assertTrue($waiter->fresh()->can('orders.create'));

        $this->actingAs($owner)->deleteJson("/api/v1/roles/{$id}")->assertJsonValidationErrorFor('role');
        $this->actingAs($owner)->putJson("/api/v1/users/{$waiter->id}/roles", ['roles' => []])->assertOk();
        $this->actingAs($owner)->deleteJson("/api/v1/roles/{$id}")->assertNoContent();
        $this->assertDatabaseMissing('roles', ['name' => 'WAITER']);
    }

    public function test_protected_roles_cannot_be_changed(): void
    {
        $owner = $this->userWith(Role::SuperAdmin);
        $superRole = RoleModel::findByName('SUPER_ADMIN');
        $staffRole = RoleModel::findByName('STAFF');

        $this->actingAs($owner)->putJson("/api/v1/roles/{$superRole->id}", ['permissions' => []])->assertForbidden();
        $this->actingAs($owner)->deleteJson("/api/v1/roles/{$staffRole->id}")->assertJsonValidationErrorFor('role');
        $this->actingAs($owner)->postJson('/api/v1/roles', ['name' => 'STAFF', 'permissions' => []])->assertJsonValidationErrorFor('name');
        $this->actingAs($owner)->postJson('/api/v1/roles', ['name' => 'bad name', 'permissions' => ['x']])
            ->assertJsonValidationErrors(['name', 'permissions.0']);
    }

    public function test_role_editors_cannot_exceed_their_own_access(): void
    {
        $admin = $this->userWith(Role::Admin);
        $staffRole = RoleModel::findByName('STAFF');
        $adminRole = RoleModel::findByName('ADMIN');

        $this->actingAs($admin)->getJson('/api/v1/roles')->assertOk()->assertJsonCount(6, 'data');
        $this->actingAs($admin)->postJson('/api/v1/roles', ['name' => 'X', 'permissions' => []])->assertForbidden();

        $admin->givePermissionTo('roles.update');
        $this->actingAs($admin)->putJson("/api/v1/roles/{$adminRole->id}", ['permissions' => []])->assertForbidden();
        $this->actingAs($admin)->putJson("/api/v1/roles/{$staffRole->id}", ['permissions' => ['roles.delete']])->assertForbidden();
        $this->actingAs($this->userWith(Role::Cashier))->getJson('/api/v1/roles')->assertForbidden();
    }

    public function test_seeding_again_keeps_role_changes(): void
    {
        RoleModel::findByName('STAFF')->revokePermissionTo('orders.create');

        $this->seed(RoleSeeder::class);

        $this->assertFalse(RoleModel::findByName('STAFF')->hasPermissionTo('orders.create'));
    }

    public function test_users_can_change_their_own_password_and_stay_signed_in(): void
    {
        $this->withHeader('Origin', 'http://localhost:3001');
        $user = User::factory()->create();
        $this->postJson('/api/v1/auth/login', ['email' => $user->email, 'password' => 'password'])->assertOk();
        $change = ['password' => self::PASSWORD, 'password_confirmation' => self::PASSWORD];

        $this->getJson('/api/v1/auth/me')->assertOk();
        $this->putJson('/api/v1/auth/password', [...$change, 'current_password' => 'wrong'])->assertJsonValidationErrorFor('current_password');
        $this->putJson('/api/v1/auth/password', [...$change, 'current_password' => 'password'])->assertNoContent();
        $this->app['auth']->forgetGuards();
        $this->getJson('/api/v1/auth/me')->assertOk();

        $this->assertTrue(Hash::check(self::PASSWORD, $user->fresh()->password));
    }

    private function userWith(Role $role): User
    {
        return User::factory()->create()->assignRole($role->value);
    }

    /**
     * @param  array<int, string>  $roles
     * @return array<string, mixed>
     */
    private function newUser(array $roles): array
    {
        return [
            'name' => 'New Person', 'email' => fake()->unique()->safeEmail(),
            'password' => self::PASSWORD, 'password_confirmation' => self::PASSWORD, 'roles' => $roles,
        ];
    }
}
