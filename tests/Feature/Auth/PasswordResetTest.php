<?php

namespace Tests\Feature\Auth;

use App\Models\User;
use Illuminate\Auth\Notifications\ResetPassword;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Notification;
use Monolog\Handler\TestHandler;
use Tests\TestCase;

class PasswordResetTest extends TestCase
{
    use RefreshDatabase;

    public function test_reset_password_link_can_be_requested(): void
    {
        Notification::fake();

        $user = User::factory()->create();

        $this->post('/forgot-password', ['email' => $user->email]);

        Notification::assertSentTo($user, ResetPassword::class);
    }

    public function test_logged_reset_link_changes_the_password_only_once(): void
    {
        config([
            'app.frontend_url' => 'https://frontend.example.com/',
            'app.frontend_password_reset_path' => '/recover/',
            'mail.default' => 'log',
            'mail.mailers.log.channel' => 'reset_test',
            'logging.channels.reset_test' => ['driver' => 'monolog', 'handler' => TestHandler::class],
        ]);
        $user = User::factory()->create(['email' => 'test+reset@example.com']);

        $this->postJson('/forgot-password', ['email' => $user->email])->assertOk()->assertJsonStructure(['status']);

        $handler = Log::channel('reset_test')->getLogger()->getHandlers()[0];
        $this->assertCount(1, $handler->getRecords());
        $this->assertSame(1, preg_match(
            '~https://frontend\.example\.com/recover/([a-zA-Z0-9]+)\?email=test%2Breset%40example\.com~',
            $handler->getRecords()[0]->message,
            $matches
        ));

        $payload = [
            'token' => $matches[1],
            'email' => $user->email,
            'password' => 'new-test-password',
            'password_confirmation' => 'new-test-password',
        ];
        $this->postJson('/reset-password', $payload)->assertOk()->assertJsonStructure(['status']);
        $this->assertTrue(Hash::check($payload['password'], $user->fresh()->password));
        $this->postJson('/reset-password', $payload)->assertUnprocessable()->assertJsonValidationErrors('email');
    }
}
