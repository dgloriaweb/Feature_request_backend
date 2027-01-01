<?php

namespace App\Http\Controllers\Api\Admin;

use App\Http\Controllers\Controller;
use App\Models\LoginAttempt;
use App\Models\User;
use App\Models\UserEvent;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Knuckles\Scribe\Attributes\Authenticated;
use Knuckles\Scribe\Attributes\Group;

#[Group('Login lockouts')]
#[Authenticated]
class LoginLockoutController extends Controller
{
    /**
     * List active lockouts
     *
     * Administrator access required. Use the lockout ID in the unlock URL. A new lockout has a new ID.
     *
     * @queryParam page integer Page number. Example: 1
     * @responseFile docs/examples/lockouts.json
     */
    public function index(): JsonResponse
    {
        $lockouts = LoginAttempt::query()->locked()
            ->orderByDesc('locked_at')
            ->orderByDesc('login_attempts.id')
            ->join('users', 'users.id', '=', 'login_attempts.user_id')
            ->select(['login_attempts.id', 'login_attempts.user_id', 'users.email', 'failed_attempts', 'locked_at'])
            ->withLockoutId()
            ->addSelect(['assistance' => UserEvent::select('details')
                ->whereColumn('user_events.user_id', 'login_attempts.user_id')
                ->whereIn('event_type', ['LOGIN_LOCKED', 'ASSISTANCE_REQUESTED'])
                ->orderByDesc('id')->limit(1),
            ])
            ->paginate(25)
            ->through(function (LoginAttempt $lockout) {
                $lockout->assistance = $lockout->assistanceDetails($lockout->assistance);
                $lockout->assistance_pending = $lockout->assistance !== null;

                $lockout->id = $lockout->lockout_id;

                return $lockout->makeHidden('lockout_id');
            });

        return response()->json($lockouts)->header('Cache-Control', 'private, no-store');
    }

    /**
     * Unlock an account
     *
     * Administrator access required. Resets failed attempts and preserves account activity. The user must sign in again.
     *
     * @urlParam id integer required Current lockout ID from the lockouts list. Example: 19
     * @response 200 {"success":true}
     * @response 404 {"message":"The requested resource was not found."}
     */
    public function unlock(Request $request, int $id): JsonResponse
    {
        $userId = UserEvent::where('event_type', 'LOGIN_LOCKED')->findOrFail($id)->user_id;
        DB::transaction(function () use ($userId, $id, $request) {
            $user = User::lockForUpdate()->findOrFail($userId);
            $attempt = $user->loginAttempt()->locked()->withLockoutId()->lockForUpdate()->firstOrFail();
            abort_unless($attempt->lockout_id === $id, 404);
            $attempt->unlock($user, $request, $request->user()->id);
        });

        return response()->json(['success' => true]);
    }
}
