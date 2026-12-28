<?php

namespace Tests\Feature\Auth;

use App\Models\User;
use Laravel\Sanctum\Sanctum;
use Tests\TestCase;

class CurrentUserNameTest extends TestCase
{
    public function test_guests_cannot_read_the_username(): void
    {
        $this->getJson('/api/user/name')->assertUnauthorized();
    }

    public function test_only_the_authenticated_users_id_and_name_are_returned(): void
    {
        $user = User::factory()->make(['id' => 2, 'name' => 'Márk Nagy']);
        Sanctum::actingAs($user);

        $this->getJson('/api/user/name?id=3')
            ->assertOk()
            ->assertExactJson(['id' => 2, 'name' => 'Márk Nagy']);
    }
}
