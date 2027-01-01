<?php

namespace App\Http\Controllers\Api\Auth;

use App\Http\Controllers\Controller;
use App\Models\Application;
use App\Models\LoginAttempt;
use App\Models\User;
use App\Models\UserEvent;
use App\Rules\PlainText;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Arr;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Support\Str;
use Knuckles\Scribe\Attributes\Group;

#[Group('Auth')]
class LoginAssistanceController extends Controller
{
    /**
     * Request help signing in
     *
     * Production acknowledges the request without disclosing account details. An optional follow-up message can be submitted for the same lockout.
     *
     * @bodyParam email string required Account email. Example: {{email}}
     * @bodyParam application_id integer Application requesting help. Example: 1
     * @bodyParam message string Optional message to the administrator. No-example
     * @response 202 {"success":true}
     */
    public function __invoke(Request $request): JsonResponse
    {
        $local = app()->environment('local', 'testing');
        $accepted = response()->json(['success' => true], 202);

        if ($request->input('company_website') !== null && $request->input('company_website') !== '') {
            return $accepted;
        }

        $data = $request->validate([
            'email' => ['required', 'string', 'email', 'max:255'],
            'application_id' => ['sometimes', 'integer', 'min:1', 'max:4294967295'],
            'message' => [
                'sometimes', 'required', 'string', new PlainText,
                'min:'.config('auth.login_assistance.message_min_length'),
                'max:'.config('auth.login_assistance.message_max_length'),
            ],
        ]);

        $email = Str::lower($data['email']);
        // Apply the same limits before looking up any account.
        if (RateLimiter::hit('login-assistance:ip:'.$request->ip()) > config('auth.login_assistance.per_ip_per_minute') ||
            RateLimiter::hit('login-assistance:email:'.hash('sha256', $email)) > config('auth.login_assistance.per_email_per_minute')) {
            return $accepted;
        }

        // Older clients send only the origin, as password login does.
        $origin = Application::fromOrigin($request->header('Origin'));
        $application = isset($data['application_id']) ? Application::find($data['application_id']) : $origin;
        if (! $application) {
            return $accepted;
        }

        $assessment = DB::transaction(function () use ($email, $application, $data, $request, $local, $origin) {
            // Login and admin unlock also lock the user first.
            $user = User::where('email', $email)->lockForUpdate()->first();
            $lockout = $user?->loginAttempt()->locked()->lockForUpdate()->first();
            if (! $lockout) {
                return;
            }

            $appId = $application->getKey();
            // Always assess this request. A previous caller's match cannot authorise a retry.
            $history = $user->events()->where('application_id', $appId);
            $reference = (clone $history)->where('event_type', 'LOGIN_SUCCESS')->first()
                ?? $history->where('event_type', 'CREATE')->first();
            $current = UserEvent::forRequest($user, 'ASSISTANCE_REQUESTED', $request, $appId);
            $details = [
                'lockout_id' => $lockout->id,
                'application_id' => $appId,
                'reference_event_id' => $reference?->id,
                'reference_event_type' => $reference?->event_type,
                ...$current->compareLogin($reference),
            ];
            $event = $user->events()->whereIn('event_type', ['LOGIN_LOCKED', 'ASSISTANCE_REQUESTED'])->reorder('id', 'desc')->first();
            if (! $lockout->assistanceDetails($event?->details)) {
                // Keep the derived percentage out of the 255-character audit column.
                $current->details = LoginAttempt::encodeAssistanceDetails(Arr::except($details, 'match_percentage'));
                $current->save();
                $event = $current;
            }

            if (isset($data['message']) && (int) $event->application_id === $appId &&
                ! $user->events()->where('event_type', 'ASSISTANCE_MESSAGE')->where('id', '>', $event->id)->exists()) {
                UserEvent::record($user, 'ASSISTANCE_MESSAGE', $request, application: $appId, details: $data['message']);
            }

            // Similarity alone is only a local simulation until ownership verification exists.
            if (! $local) {
                return null;
            }

            $details['origin_valid'] = $origin?->getKey() === $appId;
            $details['unlocked'] = $user->is_active && $details['origin_valid'] && $details['recognised'];
            if ($details['unlocked']) {
                $lockout->unlock($user, $request, null);
            }

            return $details;
        });

        if (! $assessment) {
            return $accepted;
        }

        $payload = ['success' => true, 'details' => $assessment];
        if ($assessment['unlocked']) {
            $payload['message'] = 'Your account has been retrieved. Please log in.';
        }

        return response()->json($payload, $assessment['unlocked'] ? 200 : 202)->header('Cache-Control', 'no-store');
    }
}
