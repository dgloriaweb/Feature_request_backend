<?php

namespace Tests\Feature;

use App\Models\Entry;
use App\Models\User;
use App\Models\UserEvent;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\TestCase;

class RejectEntryTest extends TestCase
{
    use RefreshDatabase;

    private User $creator;

    private Entry $entry;

    private string $url;

    private int $appId;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed();
        $this->appId = DB::table('application')->value('application_id');
        $this->creator = $this->member(3);
        $this->entry = Entry::create([
            'application_id' => $this->appId, 'member_id' => $this->creator->members()->sole()->member_id,
            'type' => 'suggestion', 'title' => 'Feedback', 'description' => 'Details',
            'category_id' => 1, 'status_id' => 0, 'user_group_id' => 3,
        ]);
        $this->url = '/api/entries/'.$this->entry->entry_id;
    }

    private function member(int $group, ?int $application = null): User
    {
        $user = User::factory()->create();
        $user->members()->create(['application_id' => $application ?? $this->appId, 'user_group_id' => $group]);

        return $user;
    }

    private function signIn(User $user): void
    {
        Auth::forgetGuards();
        $this->withToken($user->createToken('api')->plainTextToken);
    }

    private function confirm(): string
    {
        return $this->postJson($this->url.'/delete-confirmation', ['confirm' => true])
            ->assertOk()->assertJsonMissingPath('type')->assertJsonPath('expires_in', 120)->json('confirmation_token');
    }

    private function reject(string $proof)
    {
        return $this->postJson($this->url.'/delete', [], ['X-Delete-Confirmation' => $proof]);
    }

    public static function roles(): array
    {
        return [['creator', 3, 0], ['admin', 2, 1], ['superuser', 1, 0]];
    }

    #[DataProvider('roles')]
    public function test_authorized_rejection_preserves_data_and_records_one_event(string $role, int $group, int $status): void
    {
        $actor = $group === 3 ? $this->creator : $this->member($group);
        $this->signIn($actor);
        $this->entry->update(['status_id' => $status]);
        $related = ['entry_id' => $this->entry->entry_id, 'member_id' => $this->entry->member_id];
        DB::table('vote')->insert($related);
        DB::table('discussion')->insert($related + ['user_group_id' => 3, 'comment' => 'Hello', 'author_name' => 'Reader']);

        $proof = $this->confirm();
        $second = $this->confirm();
        $this->assertSame($status, $this->entry->fresh()->status_id);
        $this->reject($proof)->assertOk()->assertExactJson([
            'entry_id' => $this->entry->entry_id, 'status_id' => 6,
            'type' => 'success', 'message' => 'Feedback marked as rejected.',
        ]);
        $this->reject($proof)->assertConflict()->assertJsonPath('type', 'warning');
        $this->reject($second)->assertConflict();
        $this->assertSame(6, $this->entry->fresh()->status_id);
        $this->assertDatabaseHas('vote', $related);
        $this->assertDatabaseHas('discussion', $related);
        $event = UserEvent::where('event_type', 'ENTRY_REJECTED')->sole();
        $this->assertSame($actor->id, $event->performed_by);
        $this->assertSame($this->creator->id, $event->user_id);
        $this->assertSame($this->appId, $event->application_id);
        $this->assertNotNull($event->created_at);
        $this->assertSame(['entry_id' => $this->entry->entry_id, 'role' => $role, 'previous_status_id' => $status], json_decode($event->details, true));
    }

    public function test_reopening_feedback_after_confirmation_does_not_reject_it(): void
    {
        $this->signIn($this->creator);
        $this->confirm();
        Auth::forgetGuards();

        $this->getJson($this->url.'/delete-confirmation')->assertStatus(405);
        $this->getJson($this->url.'/delete')->assertStatus(405);
        $this->deleteJson($this->url)->assertStatus(405);
        $this->getJson('/api/user/entries?application_id='.$this->appId)
            ->assertOk()->assertJsonPath('data.0.status_id', 0)->assertJsonMissingPath('confirmation_token');
        $this->postJson($this->url.'/delete')->assertUnprocessable();
        $this->assertSame(0, $this->entry->fresh()->status_id);
        $this->assertDatabaseMissing('user_events', ['event_type' => 'ENTRY_REJECTED']);
    }

    public function test_only_an_active_bearer_token_and_explicit_fresh_confirmation_work(): void
    {
        $url = $this->url.'/delete-confirmation';
        $this->postJson($url)->assertUnauthorized();
        $this->postJson($this->url.'/delete')->assertUnauthorized();
        $this->signIn($this->creator);
        $this->postJson($url)->assertJsonValidationErrors('confirm');
        $this->postJson($url, ['confirm' => false])->assertJsonValidationErrors('confirm');
        $this->postJson($url, ['confirm' => true, 'role' => 'admin'])->assertUnprocessable();
        $this->postJson($this->url.'/delete')->assertUnprocessable();
        $proof = $this->confirm();
        $this->postJson($this->url.'/delete', ['user_id' => 1], ['X-Delete-Confirmation' => $proof])->assertUnprocessable();
        $this->travel(121)->seconds();
        $this->reject($proof)->assertConflict();
        $this->creator->is_active = false;
        $this->creator->save();
        Auth::forgetGuards();
        $this->reject($proof)->assertUnauthorized();
        $this->assertSame(0, $this->entry->fresh()->status_id);
    }

    public function test_other_members_and_admins_of_other_applications_cannot_reject(): void
    {
        $other = DB::table('application')->insertGetId(['name' => 'Other', 'slug' => 'other', 'url' => 'https://other.test', 'status' => 1], 'application_id');
        foreach ([$this->member(3), $this->member(2, $other), $this->member(1, $other)] as $user) {
            config(['auth.login_lockout.admin_ids' => [(string) $user->id]]);
            $this->signIn($user);
            $this->postJson($this->url.'/delete-confirmation', ['confirm' => true])->assertForbidden();
            $this->reject(str_repeat('a', 64))->assertForbidden();
        }
        $this->assertSame(0, $this->entry->fresh()->status_id);
    }

    public function test_status_is_checked_again_even_for_superusers(): void
    {
        $this->signIn($this->member(1));
        $proof = $this->confirm();
        foreach ([2, 3, 4, 5, 6] as $status) {
            $this->entry->update(['status_id' => $status]);
            $this->reject($proof)->assertConflict()->assertJsonStructure(['message']);
            $this->assertSame($status, $this->entry->fresh()->status_id);
        }
        $this->assertDatabaseCount('user_events', 0);
    }

    public function test_confirmation_is_bound_to_entry_and_token_and_permissions_are_rechecked(): void
    {
        $admin = $this->member(2);
        $this->signIn($admin);
        $proof = $this->confirm();
        $other = $this->entry->replicate();
        $other->save();
        $this->postJson('/api/entries/'.$other->entry_id.'/delete', [], ['X-Delete-Confirmation' => $proof])->assertConflict();
        $this->signIn($admin);
        $this->reject($proof)->assertConflict();
        $proof = $this->confirm();
        $admin->members()->update(['user_group_id' => 3]);
        $this->reject($proof)->assertForbidden();
        $this->assertSame(0, $this->entry->fresh()->status_id);
    }
}
