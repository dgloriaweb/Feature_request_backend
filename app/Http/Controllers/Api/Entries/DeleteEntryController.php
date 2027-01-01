<?php

namespace App\Http\Controllers\Api\Entries;

use App\Http\Controllers\Controller;
use App\Models\Entry;
use App\Models\Member;
use App\Models\User;
use App\Models\UserEvent;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Laravel\Sanctum\PersonalAccessToken;

class DeleteEntryController extends Controller
{
    private const CONFIRMATION_SECONDS = 120;

    /**
     * Confirm rejection
     *
     * Step 1 of 2. Put the selected entry ID in the URL. Send only the confirmation flag after the user agrees. The entry stays unchanged. The single-use token expires in 120 seconds. Up to five confirmations are allowed per minute.
     *
     * @group Feedback
     * @authenticated
     * @urlParam entry_id integer required Selected entry ID. Example: 42
     * @bodyParam confirm boolean required Explicit confirmation. Example: true
     * @response 200 {"confirmation_token":"0123456789abcdef0123456789abcdef0123456789abcdef0123456789abcdef","expires_in":120}
     * @response 409 {"message":"Only entries awaiting approval or open for voting can be rejected.","type":"warning"}
     */
    public function confirm(Request $request, string $entry_id): JsonResponse
    {
        if ($request->query() || $request->except('confirm')) {
            return response()->json(['message' => 'Send only confirm in the request body.'], 422);
        }

        $request->validate(['confirm' => ['required', 'accepted']]);

        [$entry, $creator, $role, $actor] = $this->authorizeAction($request, $entry_id);

        $proof = bin2hex(random_bytes(32));
        $key = $this->confirmationKey($request, $entry, $proof);
        $state = $this->state($entry, $creator, $role, $actor);
        abort_unless(Cache::store(config('cache.limiter'))->put($key, $state, self::CONFIRMATION_SECONDS), 503);

        return response()->json([
            'confirmation_token' => $proof,
            'expires_in' => self::CONFIRMATION_SECONDS,
        ])->header('Cache-Control', 'no-store');
    }

    /**
     * Mark feedback as rejected
     *
     * Step 2 of 2. Use the same entry ID and Bearer token as the confirmation request. Send the confirmation token in the header and leave the body empty. Only the creator, an admin or a superuser in this application may move status 0 or 1 to 6. All records are retained.
     *
     * @group Feedback
     * @authenticated
     * @urlParam entry_id integer required The entry confirmed in step 1. Example: 42
     * @header X-Delete-Confirmation {{confirmation_token}}
     * @response 200 {"entry_id":42,"status_id":6,"type":"success","message":"Feedback marked as rejected."}
     * @response 409 {"message":"Confirmation is invalid or expired. Please confirm again.","type":"warning"}
     * @response 422 {"message":"Please confirm the entry rejection first.","type":"warning"}
     */
    public function reject(Request $request, string $entry_id): JsonResponse
    {
        if ($request->all() || ! in_array(trim($request->getContent()), ['', '{}', '[]'], true)) {
            return response()->json(['message' => 'Send the entry ID in the URL only.'], 422);
        }

        $proof = $request->header('X-Delete-Confirmation', '');
        if (! preg_match('/^[a-f0-9]{64}$/D', $proof)) {
            return response()->json(['message' => 'Please confirm the entry rejection first.'], 422);
        }

        return DB::transaction(function () use ($request, $entry_id, $proof) {
            [$entry, $creator, $role, $actor] = $this->authorizeAction($request, $entry_id, true);

            // The entry lock serializes confirmation consumption and the status change.
            $key = $this->confirmationKey($request, $entry, $proof);
            if (Cache::store(config('cache.limiter'))->pull($key) !== $this->state($entry, $creator, $role, $actor)) {
                return response()->json(['message' => 'Confirmation is invalid or expired. Please confirm again.'], 409);
            }

            $previous = $entry->status_id;
            $changed = Entry::whereKey($entry->getKey())
                ->where('status_id', $previous)
                ->update(['status_id' => 6]);
            if (! $changed) {
                return response()->json(['message' => 'The entry changed. Please reload it.'], 409);
            }

            UserEvent::record($creator, 'ENTRY_REJECTED', $request, $actor->id, $entry->application_id,
                json_encode([
                    'entry_id' => $entry->getKey(),
                    'role' => $role,
                    'previous_status_id' => $previous,
                ], JSON_THROW_ON_ERROR));

            return response()->json([
                'entry_id' => $entry->getKey(),
                'status_id' => 6,
                'type' => 'success',
                'message' => 'Feedback marked as rejected.',
            ]);
        });
    }

    private function authorizeAction(Request $request, string $id, bool $lock = false): array
    {
        $token = $request->user()->currentAccessToken();
        abort_unless($request->bearerToken() && $token instanceof PersonalAccessToken, 401);

        $entry = Entry::when($lock, fn ($q) => $q->lockForUpdate())->findOrFail($id);
        $actor = User::when($lock, fn ($q) => $q->lockForUpdate())->findOrFail($request->user()->id);
        abort_unless($actor->is_active && ! $actor->loginAttempt()->locked()->exists(), 403);

        $members = Member::where('application_id', $entry->application_id)
            ->where(fn ($q) => $q->where('member_id', $entry->member_id)->orWhere('user_id', $actor->id))
            ->when($lock, fn ($q) => $q->lockForUpdate())->get();
        $owner = $members->firstWhere('member_id', $entry->member_id);
        $member = $members->firstWhere('user_id', $actor->id);
        abort_unless($owner && $member, 403);

        $role = match (true) {
            $member->user_group_id === 1 && $member->userGroup?->code === 'superuser' => 'superuser',
            $member->user_group_id === 2 && $member->userGroup?->code === 'admins' => 'admin',
            $owner->user_id === $actor->id => 'creator',
            default => abort(403),
        };

        if (! in_array($entry->status_id, [0, 1], true)) {
            abort(response()->json(['message' => 'Only entries awaiting approval or open for voting can be rejected.'], 409));
        }

        return [$entry, $owner->user()->firstOrFail(), $role, $actor];
    }

    private function confirmationKey(Request $request, Entry $entry, string $proof): string
    {
        $token = $request->user()->currentAccessToken();

        return 'reject-entry:'.hash('sha256', $token->getKey().':'.$entry->getKey().':'.$proof);
    }

    private function state(Entry $entry, User $creator, string $role, User $actor): string
    {
        return hash('sha256', json_encode([
            $actor->id, $role, $creator->id,
            $entry->application_id, $entry->member_id, $entry->status_id, $entry->updated_at,
        ], JSON_THROW_ON_ERROR));
    }
}
