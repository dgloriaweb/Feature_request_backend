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
    /** List active password lockouts. */
    public function index(): JsonResponse
    {
        $lockouts = LoginAttempt::query()->locked()
            ->orderByDesc('locked_at')
            ->orderByDesc('login_attempts.id')
            ->join('users', 'users.id', '=', 'login_attempts.user_id')
            ->select(['login_attempts.id', 'login_attempts.user_id', 'users.email', 'failed_attempts', 'locked_at'])
            ->addSelect(['assistance' => UserEvent::select('details')
                ->whereColumn('user_events.user_id', 'login_attempts.user_id')
                ->where('event_type', 'ASSISTANCE_REQUESTED')
                ->orderByDesc('id')->limit(1),
            ])
            ->paginate(25)
            ->through(function (LoginAttempt $lockout) {
                $lockout->assistance = $lockout->assistanceDetails($lockout->assistance);
                $lockout->assistance_pending = $lockout->assistance !== null;

                return $lockout;
            });

        return response()->json($lockouts)->header('Cache-Control', 'private, no-store');
    }

    /** Remove the selected lockout and its failure count. */
    public function unlock(Request $request, int $id): JsonResponse
    {
        $userId = LoginAttempt::locked()->findOrFail($id)->user_id;
        DB::transaction(function () use ($userId, $id, $request) {
            $user = User::lockForUpdate()->findOrFail($userId);
            $attempt = $user->loginAttempt()->locked()->lockForUpdate()->findOrFail($id);
            $attempt->unlock($user, $request, $request->user()->id);
        });

        return response()->json(['success' => true]);
    }
}
