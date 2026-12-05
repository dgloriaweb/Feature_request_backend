<?php

namespace App\Http\Controllers\Api\Entries;

use App\Http\Controllers\Controller;
use App\Http\Resources\EntryResource;
use App\Models\Entry;
use App\Models\Member;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Http\JsonResponse;
use Illuminate\Validation\Rule;

class CreateEntryController extends Controller
{
    public function __invoke(Request $request): EntryResource|JsonResponse
    {
        $application_id = config('app.application_id');

        if (! is_numeric($application_id) || (int) $application_id < 1) {
            return response()->json([
                'message' => 'The application context is not configured.',
            ], 503);
        }

        $application_id = (int) $application_id;

        $validated_data = $request->validate([
            'type' => ['required', 'string', 'max:255'],
            'title' => ['required', 'string', 'max:255'],
            'description' => ['required', 'string'],
            'category_id' => ['required', 'integer', Rule::exists('category', 'category_id')],
            'user_group_id' => ['required', 'integer', Rule::exists('user_group', 'user_group_id')],
            'status_id' => ['required', 'integer', Rule::exists('status', 'status_id')],
            'teacher_name' => ['sometimes', 'nullable', 'string', 'max:255'],
            'teacher_instrument' => ['sometimes', 'nullable', 'string', 'max:255'],
        ]);

        $member = Member::query()
            ->where('user_id', $request->user()->id)
            ->where('application_id', $application_id)
            ->first();

        if (! $member) {
            return response()->json([
                'message' => 'You need membership in this application to create an entry.',
            ], 403);
        }

        $entry = DB::transaction(function () use ($validated_data, $application_id, $member): Entry {
            return Entry::query()->create([
                ...$validated_data,
                'member_id' => $member->member_id,
                'application_id' => $application_id,
            ]);
        });

        return new EntryResource($entry->load([
            'category',
            'status',
            'userGroup',
            'member',
            'votes',
            'discussions',
        ]));
    }
}
