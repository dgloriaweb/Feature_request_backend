<?php

namespace Tests\Feature;

use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\TestCase;

class MemberCreationTest extends TestCase
{
    use RefreshDatabase;

    private User $admin;

    private array $key;

    protected function setUp(): void
    {
        parent::setUp();

        $this->admin = User::factory()->create();
        $this->key = ['user_id' => User::factory()->create()->id, 'application_id' => 1];
        config(['auth.login_lockout.admin_ids' => [(string) $this->admin->id]]);
        DB::table('application')->insert([
            'application_id' => 1, 'name' => 'Demo', 'slug' => 'demo', 'url' => 'https://demo.test', 'status' => 1,
        ]);
        DB::table('user_group')->insert([
            ['user_group_id' => 1, 'code' => 'superuser'],
            ['user_group_id' => 2, 'code' => 'admins'],
            ['user_group_id' => 3, 'code' => 'members'],
            ['user_group_id' => 4, 'code' => 'guests'],
        ]);
    }

    public static function restrictedGroups(): array
    {
        return [
            'superuser' => [1],
            'admin' => [2],
            'zero' => [0],
            'negative' => [-1],
            'superuser as text' => ['1'],
            'admin as text' => ['2'],
        ];
    }

    #[DataProvider('restrictedGroups')]
    public function test_members_post_rejects_group_ids_below_three(int|string $groupId): void
    {
        $this->actingAs($this->admin, 'sanctum')
            ->postJson('/api/members', $this->key + ['user_group_id' => $groupId])
            ->assertUnprocessable()->assertJsonValidationErrors('user_group_id');
        $this->assertDatabaseCount('member', 0);
    }

    public function test_lookup_and_creation_preserve_existing_membership(): void
    {
        $this->withToken($this->admin->createToken('api')->plainTextToken);
        $key = $this->key + ['initiator_user_id' => $this->admin->id];
        $url = '/api/members?'.http_build_query($key);
        $this->getJson($url)->assertOk()->assertExactJson(['member' => null]);
        $this->assertDatabaseCount('member', 0);

        $created = $this->postJson('/api/members', $key + ['user_group_id' => 3])
            ->assertCreated()->assertJsonPath('member.user_group_id', 3)
            ->assertJsonPath('member.user_id', $key['user_id'])
            ->assertJsonPath('member.application_id', 1)->json();
        $original = (array) DB::table('member')->sole();

        $this->getJson($url)->assertOk()->assertExactJson($created);
        $this->postJson('/api/members', $key + ['user_group_id' => 4])
            ->assertOk()->assertExactJson($created);
        $this->assertSame($original, (array) DB::table('member')->sole());
    }

    #[DataProvider('adminGroups')]
    public function test_admin_access_and_membership_routes_use_the_same_permission(int $groupId): void
    {
        config(['auth.login_lockout.admin_ids' => []]);
        DB::table('member')->insert(['user_id' => $this->admin->id, 'application_id' => 1, 'user_group_id' => $groupId]);
        $this->withToken($this->admin->createToken('api')->plainTextToken);
        $this->getJson('/api/user/admin-access')->assertOk()->assertJsonPath('is_admin', true);
        $this->getJson('/api/members?'.http_build_query($this->key))->assertOk()->assertExactJson(['member' => null]);
        $this->postJson('/api/members', $this->key + ['user_group_id' => 4])->assertCreated();
    }

    public static function adminGroups(): array
    {
        return ['superuser' => [1], 'admins' => [2]];
    }

    public function test_both_routes_require_admin_access_regardless_of_submitted_initiator(): void
    {
        $key = $this->key + ['initiator_user_id' => $this->admin->id];
        $url = '/api/members?'.http_build_query($key);
        $this->getJson($url)->assertUnauthorized();
        $this->postJson('/api/members', $key + ['user_group_id' => 3])->assertUnauthorized();

        $ordinary = User::factory()->create();
        DB::table('member')->insert(['user_id' => $ordinary->id, 'application_id' => 1, 'user_group_id' => 3]);
        DB::table('member')->insert(['user_id' => $this->admin->id, 'application_id' => 1, 'user_group_id' => 2]);
        $this->withToken($ordinary->createToken('api')->plainTextToken);
        $this->getJson('/api/user/admin-access')->assertOk()->assertJsonPath('is_admin', false);
        $this->getJson($url)->assertForbidden();
        $this->postJson('/api/members', $key + ['user_group_id' => 3])->assertForbidden();
        $this->assertDatabaseMissing('member', $this->key);
    }

    public function test_wrong_initiator_and_unknown_ids_are_rejected(): void
    {
        $this->withToken($this->admin->createToken('api')->plainTextToken);
        $key = $this->key + ['initiator_user_id' => $this->key['user_id']];
        $this->getJson('/api/members?'.http_build_query($key))->assertJsonValidationErrors('initiator_user_id');
        $this->postJson('/api/members', $key + ['user_group_id' => 3])->assertJsonValidationErrors('initiator_user_id');
        $this->postJson('/api/members', ['user_id' => 999, 'application_id' => 999, 'user_group_id' => 3])
            ->assertJsonValidationErrors(['user_id', 'application_id']);
        $this->postJson('/api/members', $this->key + ['user_group_id' => 999])->assertJsonValidationErrors('user_group_id');
        $this->postJson('/api/members', $this->key)->assertJsonValidationErrors('user_group_id');
        $this->assertDatabaseCount('member', 0);
    }
}
