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
        $this->assertDatabaseCount('login_attempts', 0);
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
            'login_event_id' => $login->id,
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

    public function test_origin_fallback_and_no_matching_login_are_unrecognised(): void
    {
        UserEvent::record($this->user, 'LOGIN_SUCCESS', application: 2);
        $this->lock();
        $this->postJson(self::URL, ['email' => $this->user->email, 'company_website' => ''], self::HEADERS)
            ->assertAccepted();
        $event = $this->assistance();
        $this->assertEquals(1, $event->application_id);
        $result = json_decode($event->details, true);
        $this->assertFalse($result['recognised']);
        $this->assertNull($result['login_event_id']);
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
        $lock = $this->lock();
        $this->submit();
        $admin = User::factory()->create();
        config(['auth.login_lockout.admin_ids' => [(string) $admin->id]]);
        $token = $admin->createToken('api')->plainTextToken;
        $this->withToken($token);
        $url = '/api/admin/login-lockouts';
        $this->getJson($url)->assertOk()->assertJsonPath('data.0.assistance_pending', true)
            ->assertJsonPath('data.0.assistance.recognised', false);
        $this->postJson("$url/{$lock->id}/unlock")->assertOk();
        $this->getJson($url)->assertJsonCount(0, 'data');
        Auth::forgetGuards();
        $this->withoutToken();
        $this->lock();
        $this->withToken($token);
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
