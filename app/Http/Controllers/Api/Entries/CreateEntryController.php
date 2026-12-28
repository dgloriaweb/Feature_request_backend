<?php

namespace App\Http\Controllers\Api\Entries;

use App\Http\Controllers\Controller;
use App\Http\Resources\EntryResource;
use App\Models\Entry;
use App\Models\Member;
use App\Models\UserEvent;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Http\JsonResponse;
use Illuminate\Validation\Rule;

class CreateEntryController extends Controller
{
    public function __invoke(Request $request): EntryResource|JsonResponse
    {
        $application_context = validator(
            ['application_id' => $request->query('application_id')],
            ['application_id' => ['required', 'integer', Rule::exists('application', 'application_id')]],
        )->validate();

        $application_id = (int) $application_context['application_id'];

        $member = Member::query()
            ->where('user_id', $request->user()->id)
            ->where('application_id', $application_id)
            ->first();

        if (! $member) {
            return response()->json([
                'code' => 'member_only_entry_creation',
                'message' => 'Only members can create new entries.',
            ], 403);
        }

        $validated_data = $request->validate([
            'type' => ['required', 'string', 'max:255'],
            'title' => ['required', 'string', 'max:255'],
            'description' => ['required', 'string'],
            'category_id' => ['required', 'integer', Rule::exists('category', 'category_id')->where('application_id', $application_id)],
            'status_id' => ['required', 'integer', Rule::exists('status', 'status_id')],
            'teacher_name' => ['sometimes', 'nullable', 'string', 'max:255'],
            'teacher_instrument' => ['sometimes', 'nullable', 'string', 'max:255'],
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

        return new EntryResource($entry->load([
            'category',
            'status',
            'userGroup',
            'member.user:id,name',
            'votes',
            'discussions',
        ]));
    }
}
