<?php

namespace Tests\Feature;

use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

class ListEntriesTest extends TestCase
{
    use RefreshDatabase;

    public function test_only_merged_and_rejected_entries_older_than_six_months_are_hidden(): void
    {
        $this->travelTo('2027-08-31 12:00:00');
        $this->seed();
        $appId = DB::table('application')->value('application_id');
        $old = '2027-02-28 11:59:59';
        $cutoff = '2027-02-28 12:00:00';

        foreach ([
            [5, $old, $appId],
            [6, $old, $appId],
            [5, $cutoff, $appId],
            [6, $cutoff, $appId],
            [5, now(), $appId],
            [6, now(), $appId],
            [4, $old, $appId],
            [5, now(), $appId + 1],
        ] as $index => [$status, $updated, $application]) {
            DB::table('entry')->insert([
                'entry_id' => $index + 1, 'application_id' => $application,
                'status_id' => $status, 'member_id' => 1, 'user_group_id' => 3,
                'category_id' => 1, 'type' => 'suggestion', 'title' => 'Test',
                'description' => 'Test', 'created_at' => $old, 'updated_at' => $updated,
            ]);
        }

        $response = $this->getJson("/api/entries?application_id=$appId")->assertOk();
        $this->assertSame([3, 4, 5, 6, 7], $response->json('data.*.entry_id'));
        $this->assertDatabaseCount('entry', 8);
    }
}
