<?php

namespace App\Http\Controllers\Api\Entries;

use App\Http\Controllers\Controller;
use App\Http\Resources\EntryResource;
use App\Models\Entry;
use Illuminate\Http\Resources\Json\AnonymousResourceCollection;

class ListEntriesController extends Controller
{
    public function __invoke(): AnonymousResourceCollection
    {
        return EntryResource::collection(
            Entry::query()
                ->with(['category', 'status', 'userGroup', 'member', 'votes', 'discussions'])
                ->orderBy('entry_id')
                ->get()
        );
    }
}
