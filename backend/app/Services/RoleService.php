<?php

namespace App\Services;

use App\Enums\Permission;
use App\Enums\Role;
use App\Models\User;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;
use Spatie\Permission\Models\Role as RoleModel;

class RoleService
{
    public function __construct(private AccessGuard $access) {}

    /**
     * @param  array<int, string>  $permissions
     */
    public function create(User $actor, string $name, array $permissions): RoleModel
    {
        return DB::transaction(function () use ($actor, $name, $permissions): RoleModel {
            $actor = $this->access->lockActor($actor, Permission::RolesCreate);
            $this->access->ensureGrantable($actor, $permissions);

            $role = RoleModel::create(['name' => $name, 'guard_name' => 'web']);
            $role->syncPermissions($permissions);
            $this->access->audit($actor, $role, 'role.created', new: ['name' => $name, 'permissions' => $permissions]);

            return $role;
        });
    }

    /**
     * @param  array<int, string>  $permissions
     */
    public function updatePermissions(User $actor, RoleModel $role, array $permissions): RoleModel
    {
        return DB::transaction(function () use ($actor, $role, $permissions): RoleModel {
            $actor = $this->access->lockActor($actor, Permission::RolesUpdate);
            $this->ensureEditable($actor, $role);

            $previous = $role->permissions()->pluck('name');
            $changed = $previous->diff($permissions)->merge(collect($permissions)->diff($previous));
            $this->access->ensureGrantable($actor, $changed->all());

            $role->syncPermissions($permissions);
            $this->access->audit($actor, $role, 'role.updated', ['permissions' => $previous->all()], ['permissions' => $permissions]);

            return $role;
        });
    }

    public function delete(User $actor, RoleModel $role): void
    {
        DB::transaction(function () use ($actor, $role): void {
            $actor = $this->access->lockActor($actor, Permission::RolesDelete);
            $this->ensureEditable($actor, $role);

            if (Role::tryFrom($role->name)) {
                throw ValidationException::withMessages(['role' => 'Built-in roles cannot be deleted.']);
            }

            if ($role->users()->exists()) {
                throw ValidationException::withMessages(['role' => 'Remove this role from all users before deleting it.']);
            }

            $permissions = $role->permissions()->pluck('name')->all();
            $this->access->ensureGrantable($actor, $permissions);
            $this->access->audit($actor, $role, 'role.deleted', ['name' => $role->name, 'permissions' => $permissions]);
            $role->delete();
        });
    }

    private function ensureEditable(User $actor, RoleModel $role): void
    {
        if ($role->name === Role::SuperAdmin->value) {
            throw new AuthorizationException('The Super Admin role cannot be changed.');
        }

        if ($actor->hasRole($role->name)) {
            throw new AuthorizationException('You cannot change a role that you have.');
        }
    }
}
