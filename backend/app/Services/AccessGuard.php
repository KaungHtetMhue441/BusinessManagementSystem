<?php

namespace App\Services;

use App\Enums\Permission;
use App\Enums\Role;
use App\Enums\UserStatus;
use App\Models\User;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Database\Eloquent\Model;
use Spatie\Permission\Models\Role as RoleModel;

/**
 * Checks shared by every service that changes who can do what.
 */
class AccessGuard
{
    /**
     * Locks the Super Admin role row so that concurrent access changes are applied one at a time.
     * It must be the first query of the transaction, or MySQL reads an outdated snapshot.
     */
    public function lockActor(User $actor, Permission $permission): User
    {
        RoleModel::where('name', Role::SuperAdmin->value)->lockForUpdate()->get();

        $actor = User::lockForUpdate()->findOrFail($actor->id);

        if ($actor->status !== UserStatus::Active) {
            throw new AuthorizationException('Your account is not active.');
        }

        $this->ensureHolds($actor, $permission);

        return $actor;
    }

    public function ensureHolds(User $actor, Permission $permission): void
    {
        if (! $actor->can($permission->value)) {
            throw new AuthorizationException('You are not allowed to do this.');
        }
    }

    /**
     * @param  array<int, string>  $permissions
     */
    public function ensureGrantable(User $actor, array $permissions): void
    {
        if (collect($permissions)->diff($actor->getAllPermissions()->pluck('name'))->isNotEmpty()) {
            throw new AuthorizationException('You cannot grant or remove permissions that you do not have.');
        }
    }

    public function isSuperAdmin(User $user): bool
    {
        return $user->hasRole(Role::SuperAdmin->value);
    }

    /**
     * @param  array<string, mixed>|null  $old
     * @param  array<string, mixed>|null  $new
     */
    public function audit(User $actor, Model $subject, string $action, ?array $old = null, ?array $new = null): void
    {
        $actor->auditLogs()->create([
            'action' => $action,
            'auditable_type' => $subject::class,
            'auditable_id' => $subject->getKey(),
            'old_values' => $old,
            'new_values' => $new,
            'ip_address' => request()->ip(),
            'user_agent' => request()->userAgent(),
        ]);
    }
}
