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
    public function __invoke(Request $request): AnonymousResourceCollection
    {
        $validated = $request->validate([
            'application_id' => ['required', 'integer', Rule::exists('application', 'application_id')],
        ]);

        return EntryResource::collection(
            Entry::query()
                ->where('application_id', $validated['application_id'])
                ->with(['category', 'status', 'userGroup', 'member.user:id,name', 'votes', 'discussions'])
                ->orderBy('entry_id')
                ->get()
        );
    }
}
