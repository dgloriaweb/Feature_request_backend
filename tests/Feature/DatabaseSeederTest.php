<?php

namespace Tests\Feature;

use Database\Seeders\DatabaseSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

class DatabaseSeederTest extends TestCase
{
    use RefreshDatabase;

    public function test_local_seeding_keeps_one_superuser_membership_and_repairs_the_previous_group(): void
    {
        $this->app['env'] = 'local';
        $this->seed(DatabaseSeeder::class);

        $this->assertDatabaseCount('member', 1);
        $member = DB::table('member')->sole();
        $this->assertSame(1, $member->user_id);
        $this->assertSame(1, $member->user_group_id);
        $this->assertDatabaseHas('user_group', ['user_group_id' => 1, 'code' => 'superuser']);

        DB::table('member')->where('member_id', $member->member_id)->update(['user_group_id' => 2]);
        $this->seed(DatabaseSeeder::class);
        $this->seed(DatabaseSeeder::class);

        $this->assertDatabaseCount('member', 1);
        $this->assertDatabaseHas('member', [
            'member_id' => $member->member_id,
            'user_id' => 1,
            'application_id' => $member->application_id,
            'user_group_id' => 1,
        ]);
    }
}
