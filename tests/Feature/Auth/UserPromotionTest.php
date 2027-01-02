<?php

namespace Tests\Feature\Auth;

use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

class UserPromotionTest extends TestCase
{
    use RefreshDatabase;

    public function test_promote_requires_a_matching_origin_and_adds_admin_membership_for_that_application(): void
    {
        DB::table('application')->insert([
            ['application_id' => 1, 'name' => 'App 1', 'slug' => 'app1', 'url' => 'https://app1.test', 'status' => 1],
            ['application_id' => 2, 'name' => 'App 2', 'slug' => 'app2', 'url' => 'https://app2.test', 'status' => 1],
        ]);
        DB::table('user_group')->insert([
            ['user_group_id' => 2, 'code' => 'admins'],
            ['user_group_id' => 3, 'code' => 'members'],
        ]);

        $admin = User::factory()->create();
        $target = User::factory()->create();
        $target->members()->create(['application_id' => 1, 'user_group_id' => 3]);
        $target->members()->create(['application_id' => 2, 'user_group_id' => 3]);
        config(['auth.login_lockout.admin_ids' => [(string) $admin->id]]);
        $this->withToken($admin->createToken('api')->plainTextToken);

        $this->withHeader('Origin', 'https://app1.test')
            ->postJson("/api/admin/users/{$target->id}/promote?application_id=2")
            ->assertForbidden();
        $this->assertDatabaseHas('member', [
            'user_id' => $target->id,
            'application_id' => 2,
            'user_group_id' => 3,
        ]);

        $this->withoutHeader('Origin')->withoutHeader('Referer')
            ->postJson("/api/admin/users/{$target->id}/promote?application_id=2")
            ->assertForbidden();

        $this->withoutHeader('Origin')->withHeader('Referer', 'https://app2.test/feature-requests')
            ->postJson("/api/admin/users/{$target->id}/promote?application_id=2")
            ->assertOk()
            ->assertExactJson(['message' => 'User promoted successfully.']);
        $this->assertDatabaseHas('member', [
            'user_id' => $target->id,
            'application_id' => 1,
            'user_group_id' => 3,
        ]);
        $this->assertDatabaseHas('member', [
            'user_id' => $target->id,
            'application_id' => 2,
            'user_group_id' => 3,
        ]);
        $this->assertDatabaseHas('member', [
            'user_id' => $target->id,
            'application_id' => 2,
            'user_group_id' => 2,
        ]);
        $this->getJson('/api/admin/users?application_id=2')
            ->assertOk()
            ->assertJsonPath('data.0.user.apps', [2]);
    }

    public function test_promote_reports_unexpected_group_id_and_still_adds_admin_membership(): void
    {
        DB::table('application')->insert([
            'application_id' => 2, 'name' => 'App 2', 'slug' => 'app2', 'url' => 'https://app2.test', 'status' => 1,
        ]);

        $admin = User::factory()->create();
        $target = User::factory()->create();
        $target->members()->create(['application_id' => 2, 'user_group_id' => 99]);
        config(['auth.login_lockout.admin_ids' => [(string) $admin->id]]);
        $this->withToken($admin->createToken('api')->plainTextToken)
            ->withHeader('Origin', 'https://app2.test')
            ->postJson("/api/admin/users/{$target->id}/promote?application_id=2")
            ->assertOk()
            ->assertExactJson(['message' => 'user group id was unexpected=99']);

        $this->assertDatabaseHas('member', [
            'user_id' => $target->id,
            'application_id' => 2,
            'user_group_id' => 99,
        ]);
        $this->assertDatabaseHas('member', [
            'user_id' => $target->id,
            'application_id' => 2,
            'user_group_id' => 2,
        ]);
    }

    public function test_revoke_admin_removes_only_the_selected_application_admin_membership(): void
    {
        DB::table('application')->insert([
            ['application_id' => 1, 'name' => 'App 1', 'slug' => 'app1', 'url' => 'https://app1.test', 'status' => 1],
            ['application_id' => 2, 'name' => 'App 2', 'slug' => 'app2', 'url' => 'https://app2.test', 'status' => 1],
        ]);
        DB::table('user_group')->insert([
            ['user_group_id' => 2, 'code' => 'admins'],
            ['user_group_id' => 4, 'code' => 'Member'],
        ]);

        $admin = User::factory()->create();
        $target = User::factory()->create();
        $target->members()->create(['application_id' => 1, 'user_group_id' => 4]);
        $target->members()->create(['application_id' => 1, 'user_group_id' => 2]);
        $target->members()->create(['application_id' => 2, 'user_group_id' => 4]);
        $target->members()->create(['application_id' => 2, 'user_group_id' => 2]);
        config(['auth.login_lockout.admin_ids' => [(string) $admin->id]]);
        $this->withToken($admin->createToken('api')->plainTextToken)
            ->withHeader('Origin', 'https://app1.test')
            ->postJson("/api/admin/users/{$target->id}/revoke-admin?application_id=1")
            ->assertOk()
            ->assertExactJson(['message' => 'User admin access revoked successfully.']);

        $this->assertDatabaseHas('member', [
            'user_id' => $target->id,
            'application_id' => 1,
            'user_group_id' => 4,
        ]);
        $this->assertDatabaseMissing('member', [
            'user_id' => $target->id,
            'application_id' => 1,
            'user_group_id' => 2,
        ]);
        $this->assertDatabaseHas('member', [
            'user_id' => $target->id,
            'application_id' => 2,
            'user_group_id' => 4,
        ]);
        $this->assertDatabaseHas('member', [
            'user_id' => $target->id,
            'application_id' => 2,
            'user_group_id' => 2,
        ]);
    }
}
