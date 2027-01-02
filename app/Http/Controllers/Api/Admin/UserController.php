<?php

namespace App\Http\Controllers\Api\Admin;

use App\Http\Controllers\Controller;
use App\Http\Resources\ManagedUserResource;
use App\Models\User;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

class UserController extends Controller
{
    /**
     * List members of an application
     *
     * Administrator access required. Returns 25 accounts per page, including each member's group and lockout state.
     *
     * @group Administration
     * @authenticated
     * @queryParam application_id integer required Application whose members to list. Example: 2
     * @queryParam page integer Page number. Example: 1
     * @responseFile docs/examples/users.json
     */
    public function index(Request $request): JsonResponse
    {
        $applicationId = $this->applicationId($request);
        $this->authorizeForApplication($request, $applicationId);

        $users = User::whereHas('members', fn ($query) => $query->where('application_id', $applicationId))
            ->with([
                'members' => fn ($query) => $query->where('application_id', $applicationId)->orderBy('application_id'),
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
     * @queryParam application_id integer required Application whose activity to list. Example: 2
     * @queryParam page integer Page number. Example: 1
     * @responseFile docs/examples/events.json
     */
    public function events(Request $request, int $user): JsonResponse
    {
        $applicationId = $this->applicationId($request);
        $this->authorizeForApplication($request, $applicationId);
        $subject = $this->userInApplication($user, $applicationId, ['id']);
        $events = $subject->events()
            ->where(fn ($query) => $query->where('application_id', $applicationId)->orWhereNull('application_id'))
            ->paginate(25, [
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

    private function applicationId(Request $request): int
    {
        $validated = $request->validate([
            'application_id' => ['required', 'integer', 'exists:application,application_id'],
        ]);

        return (int) $validated['application_id'];
    }

    private function authorizeForApplication(Request $request, int $applicationId): void
    {
        abort_unless($request->user()->can('is-admin-for-application', $applicationId), 403);
    }

    private function userInApplication(int $user, int $applicationId, array $columns): User
    {
        return User::whereHas('members', fn ($query) => $query->where('application_id', $applicationId))
            ->findOrFail($user, $columns);
    }
}
