<?php

namespace App\Http\Controllers\Api\Admin;

use App\Http\Controllers\Controller;
use App\Http\Resources\ManagedUserResource;
use App\Models\User;
use Illuminate\Http\JsonResponse;

class UserController extends Controller
{
    /**
     * List user accounts
     *
     * Administrator access required. Returns 25 accounts per page, including their memberships and lockout state.
     *
     * @group Administration
     * @authenticated
     * @queryParam page integer Page number. Example: 1
     * @responseFile docs/examples/users.json
     */
    public function index(): JsonResponse
    {
        $users = User::with([
            'members' => fn ($query) => $query->orderBy('application_id'),
            'members.userGroup',
            'loginAttempt' => fn ($query) => $query->withLockoutId(),
        ])->orderBy('id')->paginate(25, ['id', 'name', 'email', 'is_active']);

        return ManagedUserResource::collection($users)->response()->header('Cache-Control', 'private, no-store');
    }

    /**
     * Read user activity
     *
     * Administrator access required. Events are ordered from newest to oldest, 25 per page.
     *
     * @group Administration
     * @authenticated
     * @urlParam user integer required User ID. Example: 8
     * @queryParam page integer Page number. Example: 1
     * @responseFile docs/examples/events.json
     */
    public function events(int $user): JsonResponse
    {
        // Resolve the subject after the admin gate, including for missing IDs.
        $subject = User::findOrFail($user, ['id']);
        $events = $subject->events()->paginate(25, [
            'id', 'user_id', 'performed_by', 'application_id', 'event_type as event', 'created_at as date',
            'details', 'ip_address', 'origin', 'user_agent', 'accept_language', 'platform', 'is_mobile',
        ]);

        return response()->json($events)->header('Cache-Control', 'private, no-store');
    }

    public function disable(int $user): JsonResponse
    {
        $subject = User::findOrFail($user, ['id', 'is_active']);
        $subject->is_active = false;
        $subject->save();

        return response()->json(['message' => 'User disabled successfully.']);
    }

    public function enable(int $user): JsonResponse
    {
        $subject = User::findOrFail($user, ['id', 'is_active']);
        $subject->is_active = true;
        $subject->save();

        return response()->json(['message' => 'User enabled successfully.']);
    }
}
