<?php

namespace Tests\Feature;

use App\Enums\Role;
use App\Enums\UserStatus;
use App\Models\User;
use Database\Seeders\RoleSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\TestCase;

class AuthTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();

        $this->seed(RoleSeeder::class);
        $this->withHeader('Origin', 'http://localhost:3001');
    }

    public function test_a_user_can_log_in_read_their_profile_and_log_out(): void
    {
        $user = User::factory()->create()->assignRole(Role::Cashier->value);

        $this->postJson('/api/v1/auth/login', ['email' => $user->email, 'password' => 'password'])
            ->assertOk()
            ->assertJsonPath('data.roles', ['CASHIER'])
            ->assertJsonMissingPath('data.password')
            ->assertJsonMissingPath('data.remember_token');
        $this->assertAuthenticatedAs($user, 'web');

        $me = $this->getJson('/api/v1/auth/me')->assertOk();
        $this->assertContains('orders.create', $me->json('data.permissions'));
        $this->assertNotContains('users.view', $me->json('data.permissions'));

        $this->postJson('/api/v1/auth/logout')->assertNoContent();
        $this->assertGuest('web');
        $this->app['auth']->forgetGuards();
        $this->getJson('/api/v1/auth/me')->assertUnauthorized();

        $this->assertNotNull($user->refresh()->last_login_at);
        $this->assertDatabaseHas('audit_logs', ['user_id' => $user->id, 'action' => 'auth.logout']);
    }

    public function test_wrong_or_missing_credentials_are_rejected(): void
    {
        $user = User::factory()->create();

        $this->postJson('/api/v1/auth/login', ['email' => $user->email, 'password' => 'wrong'])
            ->assertJsonValidationErrorFor('email');
        $this->postJson('/api/v1/auth/login', [])->assertJsonValidationErrors(['email', 'password']);
        $this->assertGuest('web');
        $this->assertDatabaseHas('audit_logs', ['user_id' => null, 'action' => 'auth.login_failed']);
    }

    #[DataProvider('blockedStatuses')]
    public function test_blocked_accounts_cannot_log_in_or_keep_a_session(UserStatus $status): void
    {
        $user = User::factory()->create();
        $user->forceFill(['status' => $status])->save();

        $this->postJson('/api/v1/auth/login', ['email' => $user->email, 'password' => 'password'])
            ->assertJsonValidationErrorFor('email');
        $this->assertGuest('web');

        $this->actingAs($user)->getJson('/api/v1/auth/me')->assertUnauthorized();
        $this->assertGuest('web');
    }

    /**
     * @return array<string, array{UserStatus}>
     */
    public static function blockedStatuses(): array
    {
        return ['inactive' => [UserStatus::Inactive], 'suspended' => [UserStatus::Suspended]];
    }

    public function test_repeated_login_attempts_are_throttled(): void
    {
        $credentials = ['email' => 'nobody@example.com', 'password' => 'wrong'];

        for ($attempt = 0; $attempt < 5; $attempt++) {
            $this->postJson('/api/v1/auth/login', $credentials)->assertUnprocessable();
        }

        $this->postJson('/api/v1/auth/login', $credentials)->assertTooManyRequests();
    }

    public function test_login_is_refused_outside_the_web_application(): void
    {
        $user = User::factory()->create();

        $this->withHeader('Origin', 'http://evil.example')
            ->postJson('/api/v1/auth/login', ['email' => $user->email, 'password' => 'password'])
            ->assertBadRequest();
    }
}
