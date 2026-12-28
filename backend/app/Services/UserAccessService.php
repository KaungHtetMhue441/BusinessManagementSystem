<?php

namespace App\Services;

use App\Enums\Permission;
use App\Enums\Role;
use App\Enums\UserStatus;
use App\Models\User;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;
use Spatie\Permission\Models\Role as RoleModel;

/**
 * Every change to another user's roles or status goes through here.
 */
class UserAccessService
{
    public function __construct(private AccessGuard $access) {}

    /**
     * @param  array{name: string, email: string, password: string}  $attributes
     * @param  array<int, string>  $roles
     */
    public function create(User $actor, array $attributes, array $roles): User
    {
        return DB::transaction(function () use ($actor, $attributes, $roles): User {
            $actor = $this->access->lockActor($actor, Permission::UsersCreate);

            if ($roles !== []) {
                $this->access->ensureHolds($actor, Permission::UsersAssignRoles);
                $this->authorizeRoles($actor, $roles);
            }

            $user = User::create($attributes);
            $user->syncRoles($roles);
            $this->access->audit($actor, $user, 'user.created', new: ['name' => $user->name, 'email' => $user->email, 'roles' => $roles]);

            return $user;
        });
    }

    /**
     * @param  array{name: string, email: string}  $attributes
     */
    public function updateProfile(User $actor, User $target, array $attributes): User
    {
        return DB::transaction(function () use ($actor, $target, $attributes): User {
            [$actor, $target] = $this->lockAndAuthorize($actor, $target, Permission::UsersUpdate);
            $previous = $target->only(['name', 'email']);
            $target->update($attributes);
            $this->access->audit($actor, $target, 'user.updated', $previous, $target->only(['name', 'email']));

            return $target;
        });
    }

    public function resetPassword(User $actor, User $target, string $password): void
    {
        DB::transaction(function () use ($actor, $target, $password): void {
            [$actor, $target] = $this->lockAndAuthorize($actor, $target, Permission::UsersUpdate);
            $target->update(['password' => $password]);
            DB::table('sessions')->where('user_id', $target->id)->delete();
            $this->access->audit($actor, $target, 'user.password_reset');
        });
    }

    /**
     * @param  array<int, string>  $roles
     */
    public function syncRoles(User $actor, User $target, array $roles): User
    {
        return DB::transaction(function () use ($actor, $target, $roles): User {
            [$actor, $target] = $this->lockAndAuthorize($actor, $target, Permission::UsersAssignRoles);
            $this->authorizeRoles($actor, $roles);

            if (! in_array(Role::SuperAdmin->value, $roles, true)) {
                $this->ensureNotLastSuperAdmin($target);
            }

            $previous = $target->getRoleNames()->all();
            $target->syncRoles($roles);
            $this->access->audit($actor, $target, 'user.roles_updated', ['roles' => $previous], ['roles' => $roles]);

            return $target;
        });
    }

    public function changeStatus(User $actor, User $target, UserStatus $status): User
    {
        return DB::transaction(function () use ($actor, $target, $status): User {
            [$actor, $target] = $this->lockAndAuthorize($actor, $target, Permission::UsersUpdate);

            if ($status !== UserStatus::Active) {
                $this->ensureNotLastSuperAdmin($target);
                DB::table('sessions')->where('user_id', $target->id)->delete();
            }

            $previous = $target->status;
            $target->forceFill(['status' => $status])->save();
            $this->access->audit($actor, $target, 'user.status_updated', ['status' => $previous->value], ['status' => $status->value]);

            return $target;
        });
    }

    /**
     * @throws ValidationException
     */
    public function ensureNotLastSuperAdmin(User $target): void
    {
        $active = User::role(Role::SuperAdmin->value)->where('status', UserStatus::Active)->lockForUpdate()->pluck('id');

        if ($active->count() === 1 && $active->first() === $target->id) {
            throw ValidationException::withMessages(['user' => 'The last active Super Admin cannot be removed or deactivated.']);
        }
    }

    /**
     * @return array{User, User}
     */
    private function lockAndAuthorize(User $actor, User $target, Permission $permission): array
    {
        $actor = $this->access->lockActor($actor, $permission);
        $target = User::lockForUpdate()->findOrFail($target->id);

        if ($actor->is($target)) {
            throw new AuthorizationException('You cannot make this change to your own account.');
        }

        if ($this->access->isSuperAdmin($target) && ! $this->access->isSuperAdmin($actor)) {
            throw new AuthorizationException('Only a Super Admin can change a Super Admin.');
        }

        if ($target->getAllPermissions()->pluck('name')->diff($actor->getAllPermissions()->pluck('name'))->isNotEmpty()) {
            throw new AuthorizationException('You cannot change a user with more permissions than you.');
        }

        return [$actor, $target];
    }

    /**
     * @param  array<int, string>  $roles
     */
    private function authorizeRoles(User $actor, array $roles): void
    {
        if (in_array(Role::SuperAdmin->value, $roles, true) && ! $this->access->isSuperAdmin($actor)) {
            throw new AuthorizationException('Only a Super Admin can grant the Super Admin role.');
        }

        $this->access->ensureGrantable($actor, RoleModel::whereIn('name', $roles)->with('permissions')->get()
            ->flatMap->permissions->pluck('name')->all());
    }
}
