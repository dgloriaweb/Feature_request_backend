<?php

namespace Tests\Feature;

use App\Models\Entry;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

class UpdateEntryTest extends TestCase
{
    use RefreshDatabase;

    private User $author;

    private Entry $entry;

    private string $url;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed();
        $this->author = User::factory()->create();
        $member = $this->author->members()->create([
            'application_id' => DB::table('application')->value('application_id'),
            'user_group_id' => 3,
        ]);
        $this->entry = $member->entries()->create([
            'application_id' => $member->application_id, 'user_group_id' => 3,
            'category_id' => DB::table('category')->value('category_id'),
            'type' => 'suggestion', 'status_id' => 0, 'title' => 'Original title',
            'description' => 'Original feedback',
        ]);
        $this->entry->refresh();
        $this->url = '/api/entries/'.$this->entry->getKey();
    }

    public function test_author_can_only_change_the_description_and_repeat_saves_are_harmless(): void
    {
        $this->withToken($this->author->createToken('api')->plainTextToken);
        $payload = [
            'description' => '  Updated feedback  ', 'title' => 'Different title',
            'status_id' => 6, 'member_id' => 999, 'user_group_id' => 1,
            'application_id' => 999, 'category_id' => 999, 'type' => 'bug',
        ];
        $this->putJson($this->url, $payload)->assertOk()->assertExactJson([
            'entry_id' => $this->entry->getKey(), 'type' => 'success', 'message' => 'Description saved.',
        ]);
        $saved = $this->entry->fresh();
        $this->assertSame('Updated feedback', $saved->description);
        $this->assertEquals($this->entry->except(['description', 'updated_at']), $saved->except(['description', 'updated_at']));

        $this->travel(1)->minute();
        $this->putJson($this->url, $payload)->assertOk();
        $this->assertEquals($saved->updated_at, $saved->fresh()->updated_at);
        $this->assertSame(1, $this->author->events()->where('event_type', 'ENTRY_UPDATED')->count());
    }

    public function test_guests_and_other_users_cannot_edit_even_as_application_admin(): void
    {
        $payload = ['description' => 'Changed', 'member_id' => $this->entry->member_id];
        $this->putJson($this->url, $payload)->assertUnauthorized();
        $other = User::factory()->create();
        $other->members()->create(['application_id' => $this->entry->application_id, 'user_group_id' => 2]);
        $this->withToken($other->createToken('api')->plainTextToken);
        $this->putJson($this->url, $payload)->assertForbidden()->assertJsonStructure(['message']);
        $this->assertSame('Original feedback', $this->entry->fresh()->description);
    }

    public function test_description_must_be_nonempty_plain_text(): void
    {
        $this->withToken($this->author->createToken('api')->plainTextToken);
        foreach ([['title' => 'New title'], ['description' => '  '], ['description' => '<b>Markup</b>']] as $payload) {
            $this->putJson($this->url, $payload)->assertUnprocessable()->assertJsonValidationErrors('description');
        }
        $this->assertSame('Original feedback', $this->entry->fresh()->description);
        $this->assertDatabaseCount('user_events', 0);
    }
}
