<?php

namespace Tests\Feature\Auth;

use App\Models\LoginAttempt;
use App\Models\Member;
use App\Models\User;
use App\Models\UserEvent;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Password;
use Tests\TestCase;

class LoginLockoutTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();

        config(['auth.login_lockout.max_attempts' => 5]);
    }

    private function lock(User $user): LoginAttempt
    {
        foreach (['/login', '/login', '/login', '/api/login', '/api/login'] as $index => $route) {
            $wrong = ['email' => strtoupper($user->email), 'password' => 'wrong'];
            if ($route === '/login') {
                $this->post($route, $wrong)->assertSessionHasErrors('email');
            } elseif ($index === 4) {
                $this->postJson($route, $wrong)->assertStatus(429)->assertJsonPath('code', 'login_locked');
            } else {
                $this->postJson($route, $wrong)->assertUnprocessable()->assertJsonValidationErrors('email');
            }
            $attempt = LoginAttempt::sole();
            $this->assertSame($index + 1, $attempt->failed_attempts);
            $this->assertSame($index === 4, $attempt->locked_at !== null);
        }

        return LoginAttempt::withLockoutId()->sole();
    }

    public function test_lock_is_reported_on_the_configured_failure_and_every_password_afterwards(): void
    {
        config(['auth.login_lockout.max_attempts' => 2]);
        $user = User::factory()->create();
        $wrong = ['email' => $user->email, 'password' => 'wrong'];

        $this->postJson('/api/login', $wrong)->assertUnprocessable()
            ->assertJsonValidationErrors('email')->assertJsonPath('attempts_remaining', 1);
        $this->postJson('/api/login', $wrong)->assertStatus(429)
            ->assertJsonPath('code', 'login_locked')->assertJsonPath('attempts_remaining', 0);
        $lockedAt = LoginAttempt::sole()->locked_at;
        $this->assertNotNull($lockedAt);

        $this->travel(1)->minute();
        foreach (['/api/login', '/api/auth', '/login'] as $route) {
            foreach (['wrong', 'password'] as $password) {
                $this->postJson($route, ['email' => $user->email, 'password' => $password])
                    ->assertStatus(429)->assertJsonPath('code', 'login_locked')->assertHeaderMissing('Retry-After');
            }
        }

        $attempt = LoginAttempt::sole();
        $this->assertSame(2, $attempt->failed_attempts);
        $this->assertTrue($lockedAt->equalTo($attempt->locked_at));
        $this->assertSame(1, $user->events()->where('event_type', 'LOGIN_LOCKED')->count());
        $this->assertDatabaseCount('personal_access_tokens', 0);
        $this->assertGuest();
    }

    public function test_global_fifth_failure_and_changed_ip_and_password_cannot_bypass_lock(): void
    {
        $user = User::factory()->create();
        $this->withHeaders(['Sec-CH-UA-Mobile' => '?0', 'Sec-CH-UA-Platform' => '"Linux"', 'Accept-Language' => 'hu']);
        $attempt = $this->lock($user);
        $this->assertTrue($user->fresh()->is_active);
        $this->assertSame(['LOGIN_LOCKED', ...array_fill(0, 5, 'LOGIN_FAILED')], $user->events()->pluck('event_type')->all());
        $this->assertSame(6, $user->events()->where(['is_mobile' => false, 'platform' => 'Linux',
            'accept_language' => 'hu', 'ip_address' => '127.0.0.1'])->count());

        $this->travel(1)->year();
        $this->withServerVariables(['REMOTE_ADDR' => '2001:db8::1']);
        foreach (['/api/login', '/api/auth', '/login'] as $route) {
            $this->postJson($route, ['email' => $user->email, 'password' => 'password'])
                ->assertStatus(429)->assertJsonPath('code', 'login_locked')->assertHeaderMissing('Retry-After');
        }
        $this->assertDatabaseHas('user_events', ['event_type' => 'LOGIN_FAILED', 'ip_address' => '2001:db8::1']);
        $this->postJson('/reset-password', [
            'email' => $user->email,
            'token' => Password::createToken($user),
            'password' => 'replacement-password',
            'password_confirmation' => 'replacement-password',
        ])->assertOk();
        $this->assertSame(1, $user->events()->where('event_type', 'PASSWORD_CHANGED')->count());
        $this->postJson('/api/auth', ['email' => $user->email, 'password' => 'replacement-password'])->assertStatus(429);
        $this->assertGuest();
        $this->assertDatabaseCount('personal_access_tokens', 0);
        $this->assertTrue($attempt->locked_at->equalTo($attempt->fresh()->locked_at));
        $this->assertSame(5, $attempt->fresh()->failed_attempts);
        $this->assertSame(1, UserEvent::where('event_type', 'LOGIN_LOCKED')->count());
    }

    public function test_success_after_four_failures_clears_only_current_state(): void
    {
        $user = User::factory()->create();
        foreach (range(1, 4) as $i) {
            $this->postJson('/api/auth', ['email' => $user->email, 'password' => 'wrong'])
                ->assertUnprocessable()->assertJsonPath('attempts_remaining', 5 - $i);
        }
        $credentials = ['email' => $user->email, 'password' => 'password'];
        $this->withHeader('Sec-CH-UA-Mobile', '?1')->postJson('/api/login', $credentials)
            ->assertOk()->assertJsonStructure(['success', 'user', 'token']);
        $this->assertGuest();
        $this->assertDatabaseHas('login_attempts', ['user_id' => $user->id, 'failed_attempts' => 0, 'locked_at' => null]);
        $this->assertDatabaseCount('user_events', 5);
        $this->assertDatabaseHas('user_events', ['event_type' => 'LOGIN_SUCCESS', 'is_mobile' => true]);
        $this->postJson('/login', $credentials)->assertNoContent();
        $this->assertAuthenticatedAs($user);
        $this->assertSame(2, $user->events()->where('event_type', 'LOGIN_SUCCESS')->count());
    }

    public function test_admin_users_reports_enabled_locked_and_disabled_accounts(): void
    {
        $admin = User::factory()->create();
        $user = User::factory()->create();
        $attempt = $this->lock($user);
        DB::table('application')->insert([
            'application_id' => 2, 'name' => 'App 2', 'slug' => 'app2', 'url' => 'https://app2.test', 'status' => 1,
        ]);
        $admin->members()->create(['application_id' => 2, 'user_group_id' => 3]);
        $user->members()->create(['application_id' => 2, 'user_group_id' => 3]);
        config(['auth.login_lockout.admin_ids' => [(string) $admin->id]]);
        $this->withToken($admin->createToken('api')->plainTextToken);

        $this->getJson('/api/admin/users?application_id=2')->assertOk()
            ->assertJsonPath('data.0.account_status', 'Enabled')
            ->assertJsonPath('data.0.status', 'Active')
            ->assertJsonPath('data.1.account_status', 'Locked')
            ->assertJsonPath('data.1.status', 'Locked');

        $user->is_active = false;
        $user->save();
        $this->getJson('/api/admin/users?application_id=2')->assertOk()
            ->assertJsonPath('data.1.account_status', 'Disabled')
            ->assertJsonPath('data.1.status', 'Disabled')
            ->assertJsonPath('data.1.attempt.locked_at', $attempt->locked_at->toDateTimeString());
    }

    public function test_admin_users_only_returns_members_of_the_requested_application(): void
    {
        $admin = User::factory()->create();
        $appTwoUser = User::factory()->create();
        $appOneUser = User::factory()->create();
        $multiAppUser = User::factory()->create();
        DB::table('application')->insert([
            ['application_id' => 1, 'name' => 'App 1', 'slug' => 'app1', 'url' => 'https://app1.test', 'status' => 1],
            ['application_id' => 2, 'name' => 'App 2', 'slug' => 'app2', 'url' => 'https://app2.test', 'status' => 1],
        ]);
        $appTwoUser->members()->create(['application_id' => 2, 'user_group_id' => 3]);
        $appOneUser->members()->create(['application_id' => 1, 'user_group_id' => 3]);
        $multiAppUser->members()->create(['application_id' => 1, 'user_group_id' => 3]);
        $multiAppUser->members()->create(['application_id' => 2, 'user_group_id' => 3]);
        config(['auth.login_lockout.admin_ids' => [(string) $admin->id]]);
        $this->withToken($admin->createToken('api')->plainTextToken);

        $data = $this->getJson('/api/admin/users?application_id=2')->assertOk()
            ->assertJsonCount(2, 'data')
            ->json('data');

        $this->assertSame([$appTwoUser->id, $multiAppUser->id], array_column(array_column($data, 'user'), 'id'));
        $this->assertSame([2], $data[0]['user']['apps']);
        $this->assertSame([2], $data[1]['user']['apps']);
    }

    public function test_unlock_is_authorised_audited_once_and_preserves_disabled_status_and_history(): void
    {
        $admin = User::factory()->create();
        $user = User::factory()->create();
        $other = User::factory()->create();
        DB::table('application')->insert([
            'application_id' => 1, 'name' => 'App 1', 'slug' => 'app1', 'url' => 'https://app1.test', 'status' => 1,
        ]);
        $user->members()->create(['application_id' => 1, 'user_group_id' => 3]);
        config(['auth.login_lockout.admin_ids' => [(string) $admin->id]]);
        $attempt = $this->lock($user);
        $user->is_active = false;
        $user->save();
        $history = $user->events()->pluck('id');
        $url = "/api/admin/login-lockouts/{$attempt->lockout_id}/unlock?application_id=1";
        $this->postJson($url)->assertUnauthorized();
        Auth::forgetGuards();
        $this->withToken($other->createToken('api')->plainTextToken);
        $this->postJson($url)->assertForbidden();
        $this->getJson('/api/admin/users')->assertForbidden();
        $this->getJson("/api/admin/users/{$user->id}/events")->assertForbidden();
        $this->getJson('/api/admin/users/9999/events')->assertForbidden();
        Auth::forgetGuards();
        $this->withToken($admin->createToken('api')->plainTextToken);
        $this->getJson('/api/admin/login-lockouts?application_id=1')->assertOk()->assertJsonPath('data.0.email', $user->email);
        $this->postJson($url)->assertOk();
        $this->postJson($url)->assertNotFound();
        $this->assertDatabaseHas('login_attempts', ['user_id' => $user->id, 'failed_attempts' => 0, 'locked_at' => null]);
        $this->assertFalse($user->fresh()->is_active);
        $this->assertSame($history->count(), $user->events()->whereKey($history)->count());
        $this->assertSame($admin->id, $user->events()->where('event_type', 'LOGIN_UNLOCKED')->sole()->performed_by);
        $this->getJson("/api/admin/users/{$user->id}/events?application_id=1")->assertOk()->assertJsonPath('data.0.event', 'LOGIN_UNLOCKED');
        Auth::forgetGuards();
        $this->withoutToken()->postJson('/api/auth', ['email' => $user->email, 'password' => 'password'])->assertUnprocessable();
    }

    public function test_disabled_accounts_lose_session_and_token_access_and_enabling_preserves_lock(): void
    {
        $user = User::factory()->create();
        $token = $user->createToken('api')->plainTextToken;
        $this->lock($user);
        $this->withToken($token)->getJson('/api/user')->assertOk();
        Auth::forgetGuards();
        $user->is_active = false;
        $user->save();
        $this->getJson('/api/user')->assertUnauthorized();
        Auth::forgetGuards();
        $this->withoutToken()->withSession([Auth::guard('web')->getName() => $user->id])
            ->post('/logout')->assertRedirect();
        $this->assertGuest();
        $user->is_active = true;
        $user->save();
        $this->assertSame(1, LoginAttempt::locked()->count());
        $this->assertSame(1, $user->events()->where('event_type', 'ACCOUNT_DISABLED')->count());
        $this->assertSame(1, $user->events()->where('event_type', 'ACCOUNT_ENABLED')->count());
    }

    public function test_admin_can_enable_a_disabled_account_without_clearing_its_lockout(): void
    {
        $admin = User::factory()->create();
        $user = User::factory()->create();
        $attempt = $this->lock($user);
        $user->is_active = false;
        $user->save();
        config(['auth.login_lockout.admin_ids' => [(string) $admin->id]]);
        $this->withToken($admin->createToken('api')->plainTextToken);

        $this->postJson("/api/admin/users/{$user->id}/enable")
            ->assertOk()
            ->assertExactJson(['message' => 'User enabled successfully.']);

        $this->assertTrue($user->fresh()->is_active);
        $this->assertSame($attempt->locked_at->toDateTimeString(), $attempt->fresh()->locked_at->toDateTimeString());
        $this->assertDatabaseHas('user_events', [
            'user_id' => $user->id,
            'performed_by' => $admin->id,
            'event_type' => 'ACCOUNT_ENABLED',
        ]);
    }

    public function test_access_checks_return_a_boolean_without_exposing_admin_data(): void
    {
        $this->getJson('/api/user/admin-access')->assertUnauthorized();
        $this->head('/api/admin/users', ['Accept' => 'application/json'])->assertUnauthorized();

        DB::table('application')->insert([
            'application_id' => 1, 'name' => 'App 1', 'slug' => 'app1', 'url' => 'https://app1.test', 'status' => 1,
        ]);
        $user = User::factory()->create();
        config(['auth.login_lockout.admin_ids' => []]);
        $this->withToken($user->createToken('api')->plainTextToken);
        $this->getJson('/api/user/admin-access?application_id=1')->assertOk()->assertExactJson(['success' => true, 'is_admin' => false]);
        $this->head('/api/admin/users?application_id=1')->assertForbidden();
        $this->getJson('/api/admin/users?application_id=1')->assertForbidden();

        config(['auth.login_lockout.admin_ids' => [(string) $user->id]]);
        $this->getJson('/api/user/admin-access?application_id=1')->assertOk()->assertExactJson(['success' => true, 'is_admin' => true]);
        $this->head('/api/admin/users?application_id=1')->assertOk()->assertContent('');
        $this->getJson('/api/admin/users?application_id=1')->assertOk();
    }

    public function test_app_admin_cannot_list_users_from_another_application(): void
    {
        config(['auth.login_lockout.admin_ids' => []]);
        DB::table('application')->insert([
            ['application_id' => 1, 'name' => 'App 1', 'slug' => 'app1', 'url' => 'https://app1.test', 'status' => 1],
            ['application_id' => 2, 'name' => 'App 2', 'slug' => 'app2', 'url' => 'https://app2.test', 'status' => 1],
        ]);
        DB::table('user_group')->insert([
            ['user_group_id' => 2, 'code' => 'admins'],
            ['user_group_id' => 3, 'code' => 'members'],
        ]);
        $admin = User::factory()->create();
        $target = User::factory()->create();
        $admin->members()->create(['application_id' => 1, 'user_group_id' => 2]);
        $target->members()->create(['application_id' => 2, 'user_group_id' => 3]);
        $this->withToken($admin->createToken('api')->plainTextToken);

        $this->getJson('/api/user/admin-access?application_id=1')->assertOk()->assertJsonPath('is_admin', true);
        $this->getJson('/api/user/admin-access?application_id=2')->assertOk()->assertJsonPath('is_admin', false);
        $this->getJson('/api/admin/users?application_id=2')->assertForbidden();
    }

    public function test_app_admin_cannot_view_or_unlock_lockouts_from_another_application(): void
    {
        config(['auth.login_lockout.admin_ids' => []]);
        DB::table('application')->insert([
            ['application_id' => 1, 'name' => 'App 1', 'slug' => 'app1', 'url' => 'https://app1.test', 'status' => 1],
            ['application_id' => 2, 'name' => 'App 2', 'slug' => 'app2', 'url' => 'https://app2.test', 'status' => 1],
        ]);
        DB::table('user_group')->insert([
            ['user_group_id' => 2, 'code' => 'admins'],
            ['user_group_id' => 3, 'code' => 'members'],
        ]);
        $admin = User::factory()->create();
        $user = User::factory()->create();
        $admin->members()->create(['application_id' => 1, 'user_group_id' => 2]);
        $user->members()->create(['application_id' => 2, 'user_group_id' => 3]);
        $attempt = $this->lock($user);
        $this->withToken($admin->createToken('api')->plainTextToken);

        $this->getJson('/api/admin/login-lockouts?application_id=1')->assertOk()->assertJsonCount(0, 'data');
        $this->getJson('/api/admin/login-lockouts?application_id=2')->assertForbidden();
        $this->postJson("/api/admin/login-lockouts/{$attempt->lockout_id}/unlock?application_id=2")->assertForbidden();
        $this->assertTrue(LoginAttempt::locked()->exists());
    }

    public function test_superuser_membership_grants_all_admin_endpoints_without_an_allowlist_entry(): void
    {
        config(['auth.login_lockout.admin_ids' => []]);
        $subject = User::factory()->create();
        $attempt = $this->lock($subject);
        $user = User::factory()->create();
        DB::table('application')->insert(['application_id' => 7, 'slug' => 'demo', 'name' => 'Demo', 'url' => 'https://demo.test', 'status' => 1]);
        DB::table('user_group')->insert(['user_group_id' => 1, 'code' => 'superuser']);
        Member::create(['user_id' => $user->id, 'application_id' => 7, 'user_group_id' => 1]);
        $subject->members()->create(['application_id' => 7, 'user_group_id' => 3]);
        $this->withToken($user->createToken('api')->plainTextToken);

        $this->getJson('/api/user/admin-access?application_id=7')->assertOk()->assertJsonPath('is_admin', true);
        $this->head('/api/admin/users?application_id=7')->assertOk();
        $this->getJson('/api/admin/users?application_id=7')->assertOk();
        $this->getJson("/api/admin/users/{$subject->id}/events?application_id=7")->assertOk();
        $this->getJson('/api/admin/login-lockouts?application_id=7')->assertOk();
        $this->postJson("/api/admin/login-lockouts/{$attempt->lockout_id}/unlock?application_id=7")->assertOk();

        $user->is_active = false;
        $this->assertFalse($user->can('is-admin'));
    }

    public function test_superuser_access_requires_both_group_id_and_code_on_the_same_membership(): void
    {
        config(['auth.login_lockout.admin_ids' => []]);
        $user = User::factory()->create();
        foreach ([1 => 'guests', 2 => 'superuser'] as $id => $code) {
            DB::table('application')->insert(['application_id' => $id, 'slug' => "app$id", 'name' => $code, 'url' => "https://app$id.test", 'status' => 1]);
            DB::table('user_group')->insert(['user_group_id' => $id, 'code' => $code]);
            Member::create(['user_id' => $user->id, 'application_id' => $id, 'user_group_id' => $id]);
        }

        $this->assertFalse($user->can('is-admin'));
    }

    public function test_empty_admin_allowlist_denies_even_the_first_user(): void
    {
        config(['auth.login_lockout.admin_ids' => []]);
        $user = User::factory()->create(['id' => 1]);
        $this->withToken($user->createToken('api')->plainTextToken);
        $this->getJson('/api/admin/users')->assertForbidden();
        $this->getJson('/api/admin/login-lockouts')->assertForbidden();
        $this->postJson('/api/admin/login-lockouts/1/unlock')->assertForbidden();
    }

    public function test_malformed_login_does_not_count_and_disabled_accounts_cannot_sign_in(): void
    {
        $user = User::factory()->create();
        $this->postJson('/api/login', ['email' => $user->email])->assertUnprocessable();
        $this->assertDatabaseCount('user_events', 0);
        $user->is_active = false;
        $user->save();
        $correct = ['email' => $user->email, 'password' => 'password'];
        $this->post('/login', $correct)->assertSessionHasErrors('email');
        $this->postJson('/api/login', $correct)->assertUnprocessable();
        $this->postJson('/api/auth', $correct)->assertUnprocessable();
        $this->assertGuest();
        $this->assertDatabaseCount('login_attempts', 0);
        $this->assertDatabaseCount('personal_access_tokens', 0);
        $this->assertSame(3, $user->events()->where('event_type', 'LOGIN_FAILED')->count());
    }

    public function test_unknown_emails_are_ip_throttled_without_creating_records(): void
    {
        foreach (range(1, 20) as $i) {
            $this->postJson('/api/login', ['email' => "absent{$i}@example.com", 'password' => 'wrong'])->assertUnprocessable();
        }
        $this->postJson('/login', ['email' => 'unknown@example.com', 'password' => 'wrong'])->assertStatus(429);
        foreach (['users', 'login_attempts', 'user_events', 'personal_access_tokens'] as $table) {
            $this->assertDatabaseCount($table, 0);
        }
    }

    public function test_admin_list_has_one_row_for_two_memberships_with_distinct_groups(): void
    {
        $user = User::factory()->create();
        config(['auth.login_lockout.admin_ids' => [(string) $user->id]]);
        foreach ([1 => 'Admin', 2 => 'Member'] as $id => $code) {
            DB::table('application')->insert(['application_id' => $id, 'slug' => "app$id", 'name' => $code, 'url' => "https://app{$id}.example.com", 'status' => 1]);
            DB::table('user_group')->insert(['user_group_id' => $id, 'code' => $code]);
            Member::create(['user_id' => $user->id, 'application_id' => $id, 'user_group_id' => $id]);
        }
        $this->withToken($user->createToken('api')->plainTextToken)->getJson('/api/admin/users')
            ->assertOk()->assertJsonCount(1, 'data')->assertJsonCount(2, 'data.0.user.memberships')
            ->assertJsonPath('data.0.attempt.failed_attempts', 0)->assertJsonPath('data.0.status', 'Active')
            ->assertJsonPath('data.0.user.memberships.1.group', 'Member');
    }

    public function test_deleting_a_locked_user_removes_only_their_login_attempt_and_preserves_event_ids(): void
    {
        $user = User::factory()->create();
        $attempt = $this->lock($user);
        $other = User::factory()->create();
        $this->postJson('/api/login', ['email' => $other->email, 'password' => 'wrong'])->assertUnprocessable();

        $history = $user->events()->get(['id', 'user_id', 'performed_by'])->toArray();
        $this->assertCount(6, $history);
        $this->assertDatabaseHas('login_attempts', ['id' => $attempt->id, 'user_id' => $user->id]);

        $user->delete();

        $this->assertModelMissing($user);
        $this->assertDatabaseMissing('login_attempts', ['user_id' => $user->id]);
        $this->assertDatabaseHas('login_attempts', ['user_id' => $other->id, 'failed_attempts' => 1]);
        foreach ($history as $event) {
            $this->assertDatabaseHas('user_events', $event);
        }
    }

    public function test_unlock_requires_a_fresh_login_and_deletion_preserves_user_and_admin_ids(): void
    {
        $admin = User::factory()->create();
        config(['auth.login_lockout.admin_ids' => [(string) $admin->id]]);
        $user = User::factory()->create();
        $attempt = $this->lock($user);
        $this->withToken($admin->createToken('api')->plainTextToken)
            ->postJson("/api/admin/login-lockouts/{$attempt->lockout_id}/unlock")->assertOk();
        $this->assertSame(0, $user->tokens()->count());
        Auth::forgetGuards();
        $this->withoutToken()->postJson('/api/auth', ['email' => $user->email, 'password' => 'password'])->assertOk();
        $this->assertSame(1, $user->tokens()->count());
        $user->delete();
        $admin->delete();

        $this->assertSame(8, UserEvent::where('user_id', $user->id)->count());
        $this->assertDatabaseHas('user_events', [
            'event_type' => 'LOGIN_SUCCESS', 'user_id' => $user->id, 'performed_by' => $user->id,
        ]);
        $this->assertDatabaseHas('user_events', [
            'event_type' => 'LOGIN_UNLOCKED', 'user_id' => $user->id, 'performed_by' => $admin->id,
        ]);
    }

    public function test_origin_labels_events_without_partitioning_failures(): void
    {
        $user = User::factory()->create();
        foreach ([1, 2] as $id) {
            $origin = "https://app{$id}.example.com";
            DB::table('application')->insert(['application_id' => $id, 'slug' => "app$id", 'name' => "App $id", 'url' => $origin, 'status' => 1]);
            $this->withHeader('Origin', $origin)->postJson('/api/auth', [
                'email' => $user->email, 'password' => 'private-test-value',
            ])->assertUnprocessable();
            $this->assertDatabaseHas('user_events', ['application_id' => $id, 'origin' => $origin, 'is_mobile' => null]);
        }
        $this->assertSame(2, LoginAttempt::sole()->failed_attempts);
        $this->assertStringNotContainsString('private-test-value', UserEvent::all()->toJson());
    }
}
