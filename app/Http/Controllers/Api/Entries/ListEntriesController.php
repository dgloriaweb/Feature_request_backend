<?php

namespace App\Http\Controllers\Api\Entries;

use App\Http\Controllers\Controller;
use App\Http\Resources\EntryResource;
use App\Models\Entry;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\AnonymousResourceCollection;
use Illuminate\Validation\Rule;

class ListEntriesController extends Controller
{
    /**
     * List application feedback
     *
     * Includes category, status, author, votes and discussion. Merged and rejected entries disappear from this list six months after their last update.
     *
     * @group Feedback
     * @queryParam application_id integer required Application to list. Example: 1
     * @responseFile docs/examples/entries.json
     */
    public function __invoke(Request $request): AnonymousResourceCollection
    {
        $validated = $request->validate([
            'application_id' => ['required', 'integer', Rule::exists('application', 'application_id')],
        ]);

        return EntryResource::collection(
            Entry::query()
                ->where('application_id', $validated['application_id'])
                ->where(fn ($query) => $query
                    ->whereNotIn('status_id', [5, 6])
                    ->orWhere('updated_at', '>=', now()->subMonthsNoOverflow(6)))
                ->with(['category', 'status', 'userGroup', 'member.user:id,name', 'votes', 'discussions'])
                ->orderBy('entry_id')
                ->get()
        );
    }
}
