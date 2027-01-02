<?php

namespace App\Http\Controllers\Api\Entries;

use App\Http\Controllers\Controller;
use App\Models\Entry;
use App\Models\Member;
use App\Models\UserEvent;
use App\Rules\PlainText;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;

class CreateEntryController extends Controller
{
    /**
     * Submit feedback
     *
     * The signed-in user must belong to this application. The server looks up the member and group. Use plain text for the title, description and optional teacher details.
     *
     * @group Feedback
     * @authenticated
     * @queryParam application_id integer required Application receiving the feedback. Example: 1
     * @bodyParam type string required One of bug, feature_request, suggestion or appreciation. Example: suggestion
     * @bodyParam title string required Up to 255 characters. Example: Save a draft
     * @bodyParam description string required Feedback text. Example: Keep my draft when I leave the page.
     * @bodyParam category_id integer required Category in this application. Example: 1
     * @bodyParam status_id integer required Existing status. Use 0 for awaiting approval. Example: 0
     * @bodyParam teacher_name string Optional teacher name, up to 255 characters. No-example
     * @bodyParam teacher_instrument string Optional instrument, up to 255 characters. No-example
     * @response 201 {"entry_id":42,"type":"success","message":"Feedback submitted."}
     * @response 403 {"code":"member_only_entry_creation","message":"Only members can create new entries.","type":"warning"}
     */
    public function __invoke(Request $request): JsonResponse
    {
        $application_context = validator(
            ['application_id' => $request->query('application_id')],
            ['application_id' => ['required', 'integer', Rule::exists('application', 'application_id')]],
        )->validate();

        $application_id = (int) $application_context['application_id'];

        $member = Member::query()
            ->where('user_id', $request->user()->id)
            ->where('application_id', $application_id)
            ->orderBy('member_id')
            ->first();

        if (! $member) {
            return response()->json([
                'code' => 'member_only_entry_creation',
                'message' => 'Only members can create new entries.',
            ], 403);
        }

        $validated_data = $request->validate([
            'type' => ['required', 'string', Rule::in(['bug', 'feature_request', 'suggestion', 'appreciation'])],
            'title' => ['required', 'string', new PlainText, 'max:255'],
            'description' => ['required', 'string', new PlainText],
            'category_id' => ['required', 'integer', Rule::exists('category', 'category_id')->where('application_id', $application_id)],
            'status_id' => ['required', 'integer', Rule::exists('status', 'status_id')],
            'teacher_name' => ['sometimes', 'nullable', 'string', new PlainText, 'max:255'],
            'teacher_instrument' => ['sometimes', 'nullable', 'string', new PlainText, 'max:255'],
        ]);

        $entry = DB::transaction(function () use ($validated_data, $application_id, $member, $request): Entry {
            $entry = Entry::query()->create([
                ...$validated_data,
                'user_group_id' => $member->user_group_id,
                'member_id' => $member->member_id,
                'application_id' => $application_id,
            ]);
            UserEvent::record($request->user(), 'ENTRY_ADDED', actor: $member->user_id,
                application: $application_id, details: 'Entry #'.$entry->getKey());

            return $entry;
        });

        return response()->json([
            'entry_id' => $entry->getKey(),
            'type' => 'success',
            'message' => 'Feedback submitted.',
        ], 201);
    }
}
