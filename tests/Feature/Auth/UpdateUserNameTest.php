<?php

namespace Tests\Feature\Auth;

use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class UpdateUserNameTest extends TestCase
{
    use RefreshDatabase;

    public function test_guests_cannot_change_a_username(): void
    {
        $this->patchJson('/api/user/name', ['name' => 'New name'])->assertUnauthorized();
    }

    public function test_only_the_name_changes_and_repeat_saves_do_not_duplicate_history(): void
    {
        $user = User::factory()->create(['name' => 'Márk Nagy']);
        $this->withToken($user->createToken('api')->plainTextToken);
        $expected = ['id' => $user->id, 'name' => 'Márk Nagyi'];

        $this->patchJson('/api/user/name', $expected + ['email' => 'other@example.com', 'is_active' => false])
            ->assertOk()->assertExactJson($expected);
        $this->assertDatabaseHas('users', $expected + ['email' => $user->email, 'is_active' => true]);
        $this->patchJson('/api/user/name', ['name' => 'Márk Nagyi'])->assertOk()->assertExactJson($expected);

        $event = $user->events()->sole();
        $this->assertSame('UPDATE', $event->event_type);
        $this->assertSame($user->id, $event->performed_by);
    }

    public function test_another_users_id_and_invalid_names_are_rejected(): void
    {
        $user = User::factory()->create();
        $other = User::factory()->create();
        $this->withToken($user->createToken('api')->plainTextToken);

        $this->patchJson('/api/user/name', ['id' => $other->id, 'name' => 'Changed'])
            ->assertUnprocessable()->assertJsonValidationErrors('id');
        foreach (['   ', str_repeat('a', 256)] as $name) {
            $this->patchJson('/api/user/name', ['name' => $name])
                ->assertUnprocessable()->assertJsonValidationErrors('name');
        }

        $this->assertSame($user->name, $user->fresh()->name);
        $this->assertSame($other->name, $other->fresh()->name);
        $this->assertDatabaseCount('user_events', 0);
    }
}
