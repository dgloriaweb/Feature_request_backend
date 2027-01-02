<?php

namespace Tests\Feature;

use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Route;
use Tests\TestCase;

class ApiResponseTest extends TestCase
{
    use RefreshDatabase;

    public function test_api_errors_have_messages_and_keep_validation_details(): void
    {
        Route::get('/api/empty-error', fn () => response('', 400));
        $this->getJson('/api/empty-error')->assertBadRequest()->assertExactJson(['message' => 'The request is invalid.']);
        $this->getJson('/api/user')->assertUnauthorized()->assertJsonStructure(['message']);
        $this->head('/api/admin/users', ['Accept' => 'application/json'])->assertUnauthorized()
            ->assertHeader('X-Error-Message', 'Please sign in to continue.')->assertContent('');
        $this->getJson('/api/unknown')->assertNotFound()->assertExactJson(['message' => 'The requested resource was not found.']);
        $this->postJson('/api/user')->assertStatus(405)->assertHeader('Allow')->assertJsonStructure(['message']);
        $this->postJson('/api/register', [])->assertUnprocessable()->assertJsonValidationErrors('email')->assertJsonStructure(['message']);
        $this->getJson('/api/application-context')->assertStatus(500)
            ->assertExactJson(['message' => 'Application error. Please contact the administrators.']);
    }

    public function test_login_and_current_user_only_expose_public_account_fields(): void
    {
        $user = User::factory()->create();
        $account = $user->only(['id', 'name', 'email']);
        foreach (['/api/login', '/api/auth'] as $url) {
            $response = $this->postJson($url, ['email' => $user->email, 'password' => 'password']);
            $response->assertOk()->assertExactJson(['success' => true, 'user' => $account, 'token' => $response->json('token')]);
        }
        $this->withToken($response->json('token'))->getJson('/api/user')->assertOk()->assertExactJson($account);
    }

    public function test_feedback_server_errors_have_a_safe_error_flash(): void
    {
        Route::post('/api/entries/test-error', fn () => response()->json(['message' => 'Internal details'], 500));
        $this->postJson('/api/entries/test-error')->assertStatus(500)->assertExactJson([
            'type' => 'error',
            'message' => 'Application error. Please contact the administrators.',
        ]);
    }

    public function test_entry_creation_accepts_plain_text_and_returns_the_id_and_flash(): void
    {
        $this->seed();
        $user = User::factory()->create();
        $app = DB::table('application')->value('application_id');
        $url = "/api/entries?application_id=$app";
        $this->withToken($user->createToken('api')->plainTextToken);
        $this->postJson($url)->assertForbidden()->assertJsonPath('type', 'warning')
            ->assertJsonPath('message', 'Only members can create new entries.');
        $member = $user->members()->create(['application_id' => $app, 'user_group_id' => 3]);
        $user->members()->create(['application_id' => $app, 'user_group_id' => 2]);
        $payload = [
            'category_id' => DB::table('category')->value('category_id'),
            'type' => 'suggestion', 'title' => '  Feedback  ', 'description' => 'One & two', 'status_id' => 0,
        ];
        $this->postJson($url, ['title' => '<b>Title</b>', 'description' => '<?php echo 1; ?>'] + $payload)
            ->assertUnprocessable()->assertJsonPath('type', 'warning')->assertJsonValidationErrors(['title', 'description']);
        $this->assertDatabaseCount('entry', 0);
        $response = $this->postJson($url, $payload + ['user_group_id' => 1, 'member_id' => 999]);
        $entry = DB::table('entry')->sole();
        $response->assertCreated()->assertExactJson([
            'entry_id' => $entry->entry_id, 'type' => 'success', 'message' => 'Feedback submitted.',
        ]);
        $this->assertSame('Feedback', $entry->title);
        $this->assertSame($member->member_id, $entry->member_id);
        $this->assertSame(3, $entry->user_group_id);
    }
}
