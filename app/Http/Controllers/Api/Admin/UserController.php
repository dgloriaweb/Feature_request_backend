<?php

namespace App\Http\Controllers\Api\Admin;

use App\Http\Controllers\Controller;
use App\Http\Resources\ManagedUserResource;
use App\Models\User;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;
use Symfony\Component\HttpFoundation\Response;

class UserController extends Controller
{
    public function index(Request $request): Response
    {
        if ($request->isMethod('HEAD')) {
            $allowed = Gate::allows('manage-login-lockouts');

            // The existing client treats a JSON 200 on HEAD as permission to show admin navigation.
            return response('', 200, [
                'X-Is-Admin' => $allowed ? 'true' : 'false',
                'Content-Type' => $allowed ? 'application/json' : 'text/plain',
                'Cache-Control' => 'private, no-store',
            ]);
        }

        Gate::authorize('manage-login-lockouts');
        $users = User::with([
            'members' => fn ($query) => $query->orderBy('application_id'),
            'members.userGroup',
            'loginAttempt',
        ])->orderBy('id')->paginate(25, ['id', 'name', 'email', 'is_active']);

        return ManagedUserResource::collection($users)->response()->header('Cache-Control', 'private, no-store');
    }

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
}
