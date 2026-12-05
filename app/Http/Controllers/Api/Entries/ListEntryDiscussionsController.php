<?php

namespace App\Http\Controllers\Api\Entries;

use App\Http\Controllers\Controller;
use App\Models\Entry;
use Illuminate\Http\JsonResponse;

class ListEntryDiscussionsController extends Controller
{
    public function __invoke(Entry $entry): JsonResponse
    {
        $discussions = $entry->discussions()
            ->with('member')
            ->orderBy('discussion_id')
            ->get();

        return response()->json($discussions);
    }
}
