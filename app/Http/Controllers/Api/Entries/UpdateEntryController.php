<?php

namespace App\Http\Controllers\Api\Entries;

use App\Http\Controllers\Controller;
use App\Models\Entry;
use App\Models\UserEvent;
use App\Rules\PlainText;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;

class UpdateEntryController extends Controller
{
    /**
     * Edit my feedback
     *
     * Only the original author can edit the description. The title, category and status stay unchanged.
     *
     * @group Feedback
     * @authenticated
     * @urlParam entry_id integer required Entry to edit. Example: 42
     * @bodyParam description string required Replacement description in plain text. Example: Save my draft automatically when I leave the page.
     * @response 200 {"entry_id":42,"type":"success","message":"Description saved."}
     * @response 403 {"message":"You can only edit your own feedback.","type":"warning"}
     * @response 422 {"message":"The description field is required.","errors":{"description":["The description field is required."]},"type":"warning"}
     */
    public function __invoke(Request $request, string $entry_id): JsonResponse
    {
        $user = $request->user();
        $validated = $request->validate([
            'description' => ['required', 'string', new PlainText],
        ]);

        return DB::transaction(function () use ($user, $entry_id, $validated) {
            $entry = Entry::lockForUpdate()->findOrFail($entry_id);
            $ownsEntry = $user->members()
                ->whereKey($entry->member_id)
                ->where('application_id', $entry->application_id)
                ->exists();

            if (! $ownsEntry) {
                return response()->json(['message' => 'You can only edit your own feedback.'], 403);
            }

            $entry->description = $validated['description'];
            if ($entry->isDirty('description')) {
                $entry->saveOrFail();
                UserEvent::record($user, 'ENTRY_UPDATED', actor: $user->id,
                    application: $entry->application_id, details: 'Entry #'.$entry->getKey());
            }

            return response()->json([
                'entry_id' => $entry->getKey(),
                'type' => 'success',
                'message' => 'Description saved.',
            ]);
        });
    }
}
