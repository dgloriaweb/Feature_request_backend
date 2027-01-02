<?php

namespace Tests\Feature;

use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

class CategoryAdminTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();

        config(['auth.login_lockout.admin_ids' => []]);
        DB::table('application')->insert([
            ['application_id' => 1, 'name' => 'App 1', 'slug' => 'app1', 'url' => 'https://app1.test', 'status' => 1],
            ['application_id' => 2, 'name' => 'App 2', 'slug' => 'app2', 'url' => 'https://app2.test', 'status' => 1],
        ]);
        DB::table('user_group')->insert(['user_group_id' => 2, 'code' => 'admins']);
    }

    private function admin(int $applicationId): User
    {
        $admin = User::factory()->create();
        $admin->members()->create(['application_id' => $applicationId, 'user_group_id' => 2]);

        return $admin;
    }

    public function test_admin_can_create_a_category_in_their_application(): void
    {
        $admin = $this->admin(1);
        $this->withToken($admin->createToken('api')->plainTextToken);

        $this->postJson('/api/admin/categories?application_id=1', [
            'code' => 'feature_request',
            'name' => 'Feature request',
            'description' => 'Suggestions for new features.',
        ])->assertCreated()
            ->assertJsonPath('code', 'feature_request')
            ->assertJsonPath('name', 'Feature request')
            ->assertJsonPath('description', 'Suggestions for new features.')
            ->assertJsonPath('application_id', 1);

        $this->assertDatabaseHas('category', [
            'code' => 'feature_request',
            'application_id' => 1,
        ]);
    }

    public function test_category_code_must_be_snake_case_and_unique_per_application(): void
    {
        $admin = $this->admin(1);
        DB::table('category')->insert([
            'code' => 'already_used',
            'name' => 'Existing',
            'description' => 'Existing category.',
            'application_id' => 1,
        ]);
        config(['auth.login_lockout.admin_ids' => [(string) $admin->id]]);
        $this->withToken($admin->createToken('api')->plainTextToken);

        $payload = [
            'code' => 'already_used',
            'name' => 'Another category',
            'description' => 'Another description.',
        ];
        $this->postJson('/api/admin/categories?application_id=1', $payload)
            ->assertUnprocessable()
            ->assertJsonValidationErrors('code');
        $this->postJson('/api/admin/categories?application_id=2', $payload)
            ->assertCreated()
            ->assertJsonPath('application_id', 2);

        $this->postJson('/api/admin/categories?application_id=2', [
            ...$payload,
            'code' => 'Not_snake_case',
        ])->assertUnprocessable()->assertJsonValidationErrors('code');
    }

    public function test_update_changes_only_name_and_description_and_checks_category_ownership(): void
    {
        $admin = $this->admin(1);
        $categoryId = DB::table('category')->insertGetId([
            'code' => 'feature_request',
            'name' => 'Old name',
            'description' => 'Old description.',
            'application_id' => 1,
        ], 'category_id');
        $otherCategoryId = DB::table('category')->insertGetId([
            'code' => 'support',
            'name' => 'Support',
            'description' => 'Help and support.',
            'application_id' => 2,
        ], 'category_id');
        $this->withToken($admin->createToken('api')->plainTextToken);

        $this->postJson("/api/admin/categories/{$categoryId}?application_id=1", [
            'name' => 'Updated name',
            'description' => 'Updated description.',
        ])->assertOk()
            ->assertJsonPath('code', 'feature_request')
            ->assertJsonPath('name', 'Updated name')
            ->assertJsonPath('description', 'Updated description.')
            ->assertJsonPath('application_id', 1);

        $this->postJson("/api/admin/categories/{$categoryId}?application_id=1", [
            'name' => 'Updated name',
            'description' => 'Updated description.',
            'code' => 'changed_code',
        ])->assertUnprocessable()->assertJsonValidationErrors('code');
        $this->postJson("/api/admin/categories/{$categoryId}?application_id=1", [
            'name' => 'Updated name',
            'description' => 'Updated description.',
            'application_id' => 2,
        ])->assertUnprocessable()->assertJsonValidationErrors('application_id');
        $this->postJson("/api/admin/categories/{$otherCategoryId}?application_id=1", [
            'name' => 'Updated name',
            'description' => 'Updated description.',
        ])->assertNotFound();

        $this->assertDatabaseHas('category', [
            'category_id' => $categoryId,
            'code' => 'feature_request',
            'application_id' => 1,
        ]);
    }

    public function test_admin_cannot_create_categories_for_another_application(): void
    {
        $admin = $this->admin(1);
        $this->withToken($admin->createToken('api')->plainTextToken);

        $this->postJson('/api/admin/categories?application_id=2', [
            'code' => 'feature_request',
            'name' => 'Feature request',
            'description' => 'Suggestions for new features.',
        ])->assertForbidden();
    }
}
