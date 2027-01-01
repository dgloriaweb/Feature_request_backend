<?php

namespace App\Http\Controllers\Api\Entries;

use App\Http\Controllers\Controller;
use App\Models\Entry;
use Illuminate\Http\JsonResponse;

class ListEntryDiscussionsController extends Controller
{
    /**
     * Read a discussion
     *
     * @group Feedback
     * @urlParam entry_entry_id integer required Entry ID from the feedback list. Example: 42
     * @responseFile docs/examples/discussions.json
     */
    public function __invoke(Entry $entry): JsonResponse
    {
        $discussions = $entry->discussions()
            ->with('member')
            ->orderBy('discussion_id')
            ->get();

        return response()->json($discussions);
    }
}
