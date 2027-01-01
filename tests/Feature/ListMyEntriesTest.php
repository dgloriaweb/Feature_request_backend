<?php

namespace Tests\Feature;

use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

class ListMyEntriesTest extends TestCase
{
    use RefreshDatabase;

    public function test_only_the_signed_in_users_entries_for_the_selected_application_are_returned(): void
    {
        $this->seed();
        $app = DB::table('application')->value('application_id');
        $otherApp = DB::table('application')->insertGetId([
            'slug' => 'other', 'name' => 'Other', 'url' => 'https://other.test', 'status' => 1,
        ], 'application_id');
        $user = User::factory()->create();
        $other = User::factory()->create();
        $url = "/api/user/entries?application_id=$app";

        $this->getJson($url)->assertUnauthorized();
        $this->withToken($user->createToken('api')->plainTextToken);
        $this->getJson('/api/user/entries')->assertUnprocessable()->assertJsonValidationErrors('application_id');
        $this->getJson($url)->assertOk()->assertExactJson(['data' => []]);

        foreach ([[$other, $app], [$user, $otherApp], [$user, $app]] as [$author, $applicationId]) {
            $member = $author->members()->create(['application_id' => $applicationId, 'user_group_id' => 3]);
            foreach ([0, 5, 6] as $status) {
                DB::table('entry')->insert([
                    'application_id' => $applicationId, 'member_id' => $member->member_id,
                    'category_id' => 1, 'user_group_id' => 3, 'status_id' => $status,
                    'type' => 'suggestion', 'title' => 'Idea', 'description' => 'Details',
                    'created_at' => now()->subYear(), 'updated_at' => now()->subYear(),
                ]);
            }
        }

        $response = $this->getJson($url."&user_id=$other->id")->assertOk()->assertJsonCount(3, 'data');
        $this->assertSame([0, 5, 6], $response->json('data.*.status_id'));
        $this->assertSame([$member->member_id], array_unique($response->json('data.*.member_id')));
    }
}
