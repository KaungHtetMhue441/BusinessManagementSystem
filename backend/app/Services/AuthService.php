<?php

namespace App\Services;

use App\Enums\UserStatus;
use App\Models\AuditLog;
use App\Models\User;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

class AuthService
{
    /**
     * @param  array{email: string, password: string}  $credentials
     *
     * @throws ValidationException
     */
    public function login(Request $request, array $credentials): User
    {
        $guard = Auth::guard('web');

        if (! $guard->validate($credentials)) {
            $attempted = $guard->getLastAttempted();
            AuditLog::create([
                'action' => 'auth.login_failed',
                'auditable_type' => User::class,
                'auditable_id' => $attempted?->id ?? 0,
                'new_values' => ['email' => $credentials['email']],
                'ip_address' => $request->ip(),
                'user_agent' => $request->userAgent(),
            ]);

            throw ValidationException::withMessages(['email' => __('auth.failed')]);
        }

        /** @var User $user */
        $user = $guard->getLastAttempted();

        if ($user->status !== UserStatus::Active) {
            $this->audit($request, $user, 'auth.login_denied');

            throw ValidationException::withMessages(['email' => 'This account is not active.']);
        }

        $guard->login($user);
        $request->session()->regenerate();

        $user->forceFill(['last_login_at' => now()])->save();
        $this->audit($request, $user, 'auth.login');

        return $user;
    }

    public function logout(Request $request): void
    {
        $this->audit($request, $request->user(), 'auth.logout');

        Auth::guard('web')->logout();
        $request->session()->invalidate();
        $request->session()->regenerateToken();
    }

    public function changePassword(Request $request, string $password): void
    {
        /** @var User $user */
        $user = $request->user();
        $user->update(['password' => $password]);

        $request->session()->regenerate();
        DB::table('sessions')->where('user_id', $user->id)->where('id', '!=', $request->session()->getId())->delete();
        $this->audit($request, $user, 'auth.password_changed');
    }

    private function audit(Request $request, User $user, string $action): void
    {
        $user->auditLogs()->create([
            'action' => $action,
            'auditable_type' => User::class,
            'auditable_id' => $user->id,
            'ip_address' => $request->ip(),
            'user_agent' => $request->userAgent(),
        ]);
    }
}
