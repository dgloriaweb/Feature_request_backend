<?php

namespace App\Http\Controllers\Api\Entries;

use App\Http\Controllers\Controller;
use App\Http\Resources\EntryResource;
use App\Models\Entry;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\AnonymousResourceCollection;

class ListMyEntriesController extends Controller
{
    /**
     * List my feedback
     *
     * Returns your entries in this application, including older merged and rejected feedback. An empty history returns an empty data array.
     *
     * @group Feedback
     * @authenticated
     * @queryParam application_id integer required Application to list. Example: 1
     * @responseFile docs/examples/my-entries.json
     */
    public function __invoke(Request $request): AnonymousResourceCollection
    {
        $validated = $request->validate([
            'application_id' => ['required', 'integer', 'exists:application,application_id'],
        ]);

        $applicationId = (int) $validated['application_id'];
        $memberships = $request->user()->members()
            ->where('application_id', $applicationId)
            ->select('member_id');

        return EntryResource::collection(
            Entry::where('application_id', $applicationId)
                ->whereIn('member_id', $memberships)
                ->orderBy('entry_id')
                ->get()
        );
    }
}
