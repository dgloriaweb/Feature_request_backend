<?php

namespace Tests\Feature\Auth;

use App\Models\LoginAttempt;
use App\Models\User;
use App\Models\UserEvent;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Notification;
use Tests\TestCase;

class LoginAssistanceTest extends TestCase
{
    use RefreshDatabase;

    private const URL = '/api/login-assistance';

    private const HEADERS = [
        'Origin' => 'https://app1.example.com',
        'User-Agent' => 'Test browser',
        'Accept-Language' => 'en-GB',
        'Sec-CH-UA-Platform' => '"Linux"',
        'Sec-CH-UA-Mobile' => '?0',
    ];

    private User $user;

    protected function setUp(): void
    {
        parent::setUp();
        config(['auth.login_lockout.max_attempts' => 1]);
        foreach ([1, 2] as $id) {
            DB::table('application')->insert([
                'application_id' => $id, 'name' => "App $id", 'slug' => "app$id",
                'url' => "https://app$id.example.com", 'status' => 1,
            ]);
        }
        $this->user = User::factory()->create();
    }

    private function lock(): LoginAttempt
    {
        $this->postJson('/api/login', ['email' => $this->user->email, 'password' => 'wrong'])
            ->assertStatus(429)->assertJsonPath('code', 'login_locked');

        return LoginAttempt::sole();
    }

    private function submit(array $fields = []): void
    {
        $this->postJson(self::URL, $fields + ['email' => strtoupper($this->user->email), 'application_id' => 1])
            ->assertAccepted()->assertJson(['success' => true]);
    }

    private function assistance(): UserEvent
    {
        return $this->user->events()->where('event_type', 'ASSISTANCE_REQUESTED')->sole();
    }

    private function matchingLockout(): void
    {
        Notification::fake();
        $this->withHeaders(self::HEADERS);
        $this->postJson('/api/login', ['email' => $this->user->email, 'password' => 'password'])->assertOk();
        $this->lock();
    }

    private function registerAndLock(): UserEvent
    {
        $this->withHeaders(self::HEADERS);
        $this->postJson('/api/register', [
            'email' => 'new@example.com', 'application_id' => 1,
            'password' => 'password', 'password_confirmation' => 'password',
        ])->assertCreated();
        $this->user = User::where('email', 'new@example.com')->sole();
        $creation = $this->user->events()->sole();
        $this->assertSame('CREATE', $creation->event_type);
        $this->lock();

        return $creation;
    }

    public function test_new_account_is_recognised_from_registration_without_a_login(): void
    {
        $creation = $this->registerAndLock();
        $this->postJson(self::URL, ['email' => $this->user->email])->assertOk()
            ->assertJsonPath('details.match_percentage', 100)
            ->assertJsonPath('details.matches.origin', true)
            ->assertJsonPath('details.unlocked', true);
        $details = json_decode($this->assistance()->details, true);
        $this->assertSame($creation->id, $details['reference_event_id']);
        $this->assertSame('CREATE', $details['reference_event_type']);
        $this->assertTrue($details['recognised']);
    }

    public function test_registration_mismatch_uses_configured_threshold_and_never_unlocks_in_production(): void
    {
        $this->registerAndLock();
        $this->withHeader('User-Agent', 'Changed browser');
        $payload = ['email' => $this->user->email];
        $this->postJson(self::URL, $payload)->assertAccepted()
            ->assertJsonPath('details.matches.user_agent', false)
            ->assertJsonPath('details.match_percentage', 80)
            ->assertJsonPath('details.recognised', false)
            ->assertJsonPath('details.unlocked', false);

        config(['auth.login_assistance.unlock_threshold' => 80]);
        $this->app['env'] = 'production';
        $this->postJson(self::URL, $payload)->assertAccepted()->assertExactJson(['success' => true]);
        $this->assertTrue(LoginAttempt::locked()->exists());
        $this->app['env'] = 'testing';
        $this->postJson(self::URL, $payload)->assertOk()->assertJsonPath('details.recognised', true);
    }

    public function test_latest_registration_is_used_when_only_another_application_has_a_login(): void
    {
        $this->freezeTime();
        UserEvent::record($this->user, 'CREATE', application: 1);
        UserEvent::record($this->user, 'CREATE', application: 1);
        $latest = $this->user->events()->firstOrFail();
        UserEvent::record($this->user, 'CREATE', application: 2);
        UserEvent::record($this->user, 'LOGIN_SUCCESS', application: 2);
        $this->lock();
        $this->submit();
        $details = json_decode($this->assistance()->details, true);
        $this->assertSame($latest->id, $details['reference_event_id']);
        $this->assertSame('CREATE', $details['reference_event_type']);
        $this->assertFalse($details['recognised']);
    }

    public function test_large_audit_ids_fit_the_column_and_preserve_admin_details(): void
    {
        $lock = new LoginAttempt;
        $lock->id = PHP_INT_MAX;
        $details = [
            'lockout_id' => $lock->id,
            'application_id' => 4294967295,
            'reference_event_id' => PHP_INT_MAX,
            'reference_event_type' => 'LOGIN_SUCCESS',
            'recognised' => false,
            'matches' => array_fill_keys(['origin', 'user_agent', 'accept_language', 'platform', 'is_mobile'], false),
            'ip_match' => false,
        ];
        $json = LoginAttempt::encodeAssistanceDetails($details);
        $this->assertLessThanOrEqual(255, strlen($json));
        $this->assertSame($details, $lock->assistanceDetails($json));
    }

    public function test_local_full_match_unlocks_and_returns_current_assessment_without_mail(): void
    {
        $this->matchingLockout();
        $payload = ['email' => $this->user->email, 'company_website' => ''];
        $this->postJson(self::URL, $payload, ['Accept-Language' => 'fr'])
            ->assertAccepted()->assertJsonPath('details.match_percentage', 80)
            ->assertJsonPath('details.matches.accept_language', false)
            ->assertJsonPath('details.unlocked', false)->assertJsonMissingPath('message');
        $this->postJson(self::URL, $payload)->assertOk()
            ->assertJsonPath('message', 'Your account has been retrieved. Please log in.')
            ->assertJsonPath('details.match_percentage', 100)
            ->assertJsonPath('details.ip_match', true)
            ->assertJsonPath('details.unlocked', true);
        $this->assertDatabaseHas('login_attempts', ['user_id' => $this->user->id, 'failed_attempts' => 0, 'locked_at' => null]);
        $this->assertDatabaseHas('user_events', ['event_type' => 'LOGIN_UNLOCKED', 'user_id' => $this->user->id]);
        $this->assistance();
        $this->assertGuest();
        Notification::assertNothingSent();
        $this->postJson('/api/login', ['email' => $this->user->email, 'password' => 'password'])->assertOk();
    }

    public function test_wrong_origin_or_disabled_account_cannot_unlock(): void
    {
        $this->matchingLockout();
        $payload = ['email' => $this->user->email, 'application_id' => 1];
        $this->postJson(self::URL, $payload, ['Origin' => 'https://app2.example.com'])
            ->assertAccepted()->assertJsonPath('details.origin_valid', false)
            ->assertJsonPath('details.match_percentage', 100)->assertJsonPath('details.unlocked', false);
        $this->user->is_active = false;
        $this->user->save();
        $this->postJson(self::URL, $payload)->assertAccepted()->assertJsonPath('details.unlocked', false);
        $this->assertTrue(LoginAttempt::locked()->exists());
    }

    public function test_production_keeps_full_matches_private_and_locked(): void
    {
        $this->matchingLockout();
        $this->app['env'] = 'production';
        $this->postJson(self::URL, ['email' => $this->user->email])
            ->assertAccepted()->assertExactJson(['success' => true]);
        $this->assertTrue(LoginAttempt::locked()->exists());
        $this->assertTrue(json_decode($this->assistance()->details, true)['recognised']);
        Notification::assertNothingSent();
    }

    public function test_compares_latest_success_for_requested_application_independently_of_ip(): void
    {
        Notification::fake();
        $credentials = ['email' => $this->user->email, 'password' => 'password'];
        $this->withHeaders(self::HEADERS);
        $this->postJson('/api/login', $credentials, ['User-Agent' => 'Older browser'])->assertOk();
        $this->postJson('/api/login', $credentials)->assertOk();
        $login = $this->user->events()->first();
        UserEvent::record($this->user, 'CREATE', application: 1);
        $this->postJson('/api/login', $credentials, ['Origin' => 'https://app2.example.com'])->assertOk();
        $lock = $this->lock();
        $this->withServerVariables(['REMOTE_ADDR' => '192.0.2.1']);
        $this->submit();
        $event = $this->assistance();
        $this->assertEquals(1, $event->application_id);
        $this->assertSame('192.0.2.1', $event->ip_address);
        $this->assertFalse($event->is_mobile);
        $this->assertSame('Linux', $event->platform);
        $this->assertSame([
            'lockout_id' => $lock->id,
            'application_id' => 1,
            'reference_event_id' => $login->id,
            'reference_event_type' => 'LOGIN_SUCCESS',
            'recognised' => false,
            'matches' => ['origin' => true, 'user_agent' => true, 'accept_language' => true,
                'platform' => true, 'is_mobile' => true],
            'ip_match' => false,
        ], json_decode($event->details, true));
        $this->assertTrue(LoginAttempt::locked()->whereKey($lock->id)->exists());
        $this->assertGuest();
        Notification::assertNothingSent();
    }

    public function test_changed_and_missing_fields_are_not_matches_even_on_same_ip(): void
    {
        $this->withHeaders(self::HEADERS);
        $this->postJson('/api/login', ['email' => $this->user->email, 'password' => 'password'])->assertOk();
        $this->lock();
        $this->withHeaders(['Sec-CH-UA-Mobile' => '?1', 'Accept-Language' => '']);
        $this->submit();
        $result = json_decode($this->assistance()->details, true);
        $this->assertFalse($result['recognised']);
        $this->assertFalse($result['matches']['is_mobile']);
        $this->assertNull($result['matches']['accept_language']);
        $this->assertTrue($result['ip_match']);
    }

    public function test_no_reference_for_this_user_and_application_is_unrecognised(): void
    {
        UserEvent::record($this->user, 'LOGIN_SUCCESS', application: 2);
        UserEvent::record($this->user, 'CREATE', application: 2);
        UserEvent::record(User::factory()->create(), 'CREATE', application: 1);
        $this->lock();
        $this->postJson(self::URL, ['email' => $this->user->email, 'company_website' => ''], self::HEADERS)
            ->assertAccepted();
        $event = $this->assistance();
        $this->assertEquals(1, $event->application_id);
        $result = json_decode($event->details, true);
        $this->assertFalse($result['recognised']);
        $this->assertNull($result['reference_event_id']);
        $this->assertNull($result['reference_event_type']);
        $this->assertNull($result['ip_match']);
        $this->assertSame(array_fill(0, 5, null), array_values($result['matches']));
    }

    public function test_only_one_request_and_message_per_lockout_even_across_applications_and_days(): void
    {
        $this->lock();
        $this->submit();
        $this->travel(2)->days();
        $this->submit(['application_id' => 2]);
        $message = str_repeat('a', 255);
        $this->submit(['message' => $message]);
        $this->submit(['message' => 'again']);
        $this->assertEquals(1, $this->assistance()->application_id);
        $this->assertSame($message, $this->user->events()->where('event_type', 'ASSISTANCE_MESSAGE')->sole()->details);
    }

    public function test_admin_pending_flag_is_scoped_to_lockout_even_when_relocked_in_same_second(): void
    {
        $this->freezeTime();
        $this->user->members()->create(['application_id' => 1, 'user_group_id' => 4]);
        $lock = $this->lock();
        $this->submit();
        $admin = User::factory()->create();
        config(['auth.login_lockout.admin_ids' => [(string) $admin->id]]);
        $token = $admin->createToken('api')->plainTextToken;
        $this->withToken($token);
        $url = '/api/admin/login-lockouts?application_id=1';
        $this->getJson($url)->assertOk()->assertJsonPath('data.0.assistance_pending', true)
            ->assertJsonPath('data.0.assistance.recognised', false);
        $lockoutId = $this->getJson($url)->json('data.0.id');
        $this->getJson('/api/admin/users?application_id=1')->assertJsonPath('data.0.attempt.id', $lockoutId);
        $this->postJson("/api/admin/login-lockouts/$lockoutId/unlock?application_id=1")->assertOk();
        $this->getJson($url)->assertJsonCount(0, 'data');
        Auth::forgetGuards();
        $this->withoutToken();
        $this->lock();
        $this->withToken($token);
        $this->postJson("/api/admin/login-lockouts/$lockoutId/unlock?application_id=1")->assertNotFound();
        $this->getJson($url)->assertJsonPath('data.0.assistance_pending', false)
            ->assertJsonPath('data.0.assistance', null);
        $this->submit();
        $this->getJson($url)->assertJsonPath('data.0.assistance_pending', true);
        $this->assertSame(2, $this->user->events()->where('event_type', 'ASSISTANCE_REQUESTED')->count());
    }

    public function test_unknown_user_unlocked_user_invalid_application_and_honeypot_are_ignored(): void
    {
        $this->submit(['email' => 'unknown@example.com']);
        $this->submit();
        $this->lock();
        $this->submit(['application_id' => 999]);
        $this->submit(['company_website' => 'spam']);
        $this->assertDatabaseMissing('user_events', ['event_type' => 'ASSISTANCE_REQUESTED']);
    }

    public function test_rate_limits_apply_before_account_lookup(): void
    {
        config(['auth.login_assistance.per_email_per_minute' => 1, 'auth.login_assistance.per_ip_per_minute' => 2]);
        $this->submit();
        $this->lock();
        $this->submit();
        $this->assertDatabaseMissing('user_events', ['event_type' => 'ASSISTANCE_REQUESTED']);
        $this->travel(61)->seconds();
        $this->submit(['email' => 'one@example.com']);
        $this->submit(['email' => 'two@example.com']);
        $this->submit();
        $this->assertDatabaseMissing('user_events', ['event_type' => 'ASSISTANCE_REQUESTED']);
        $this->travel(61)->seconds();
        $this->submit(['message' => 'hello']);
        $this->assertDatabaseHas('user_events', ['event_type' => 'ASSISTANCE_MESSAGE', 'details' => 'hello']);
    }

    public function test_email_application_and_message_are_validated(): void
    {
        config(['auth.login_assistance.message_min_length' => 10, 'auth.login_assistance.message_max_length' => 20]);
        $this->postJson(self::URL, ['email' => 'invalid', 'application_id' => 'bad'])
            ->assertJsonValidationErrors(['email', 'application_id']);
        foreach ([9, 21] as $length) {
            $this->postJson(self::URL, ['email' => 'mark@example.com', 'application_id' => 1, 'message' => str_repeat('a', $length)])
                ->assertUnprocessable()->assertJsonValidationErrors('message');
        }
    }
}
