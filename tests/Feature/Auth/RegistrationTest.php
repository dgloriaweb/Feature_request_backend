<?php

namespace Tests\Feature\Auth;

use App\Models\User;
use App\Models\UserEvent;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

class RegistrationTest extends TestCase
{
    use RefreshDatabase;

    public function test_new_users_can_register(): void
    {
        $response = $this->post('/register', $this->registration());

        $this->assertAuthenticated();
        $response->assertNoContent();
        $this->assertCreationRecorded();
    }

    public function test_api_registration_records_one_creation_event(): void
    {
        $this->postJson('/api/register', $this->registration())->assertCreated()->assertJsonStructure(['token']);
        $this->assertCreationRecorded();
    }

    private function registration(): array
    {
        $this->withServerVariables(['REMOTE_ADDR' => '192.0.2.10'])->withHeaders([
            'Origin' => 'https://example.com',
            'User-Agent' => 'Registration browser',
            'Accept-Language' => 'hu-HU',
            'Sec-CH-UA-Platform' => '"Android"',
            'Sec-CH-UA-Mobile' => '?1',
        ]);
        DB::table('application')->insert([
            'application_id' => 1, 'name' => 'Example', 'slug' => 'example', 'url' => 'https://example.com', 'status' => 1,
        ]);
        DB::table('user_group')->insert(['user_group_id' => 4, 'code' => 'Member']);

        return [
            'application_id' => 1,
            'name' => 'Test User',
            'email' => 'test@example.com',
            'password' => 'password',
            'password_confirmation' => 'password',
        ];
    }

    private function assertCreationRecorded(): void
    {
        $user = User::sole();
        $this->assertTrue($user->is_active);
        $event = UserEvent::sole();
        $this->assertSame('CREATE', $event->event_type);
        $this->assertSame($user->id, $event->user_id);
        $this->assertSame(1, $event->application_id);
        $this->assertSame('https://example.com', $event->origin);
        $this->assertSame('Registration browser', $event->user_agent);
        $this->assertSame('hu-HU', $event->accept_language);
        $this->assertSame('Android', $event->platform);
        $this->assertTrue($event->is_mobile);
        $this->assertSame('192.0.2.10', $event->ip_address);
    }
}
