<?php

namespace App\Http\Requests\Auth;

use App\Models\Application;
use App\Models\User;
use App\Models\UserEvent;
use Illuminate\Auth\Events\Lockout;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Http\Exceptions\HttpResponseException;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;
use LogicException;

class LoginRequest extends FormRequest
{
    public function rules(): array
    {
        return [
            'email' => ['required', 'string', 'email', 'max:255'],
            'password' => ['required', 'string'],
        ];
    }

    public function authenticate(): void
    {
        $this->attempt(false);
    }

    public function authenticateForToken(): array
    {
        return $this->attempt(true);
    }

    private function attempt(bool $token): array
    {
        $maxAttempts = config('auth.login_lockout.max_attempts');
        if (! $maxAttempts) {
            throw new LogicException('LOGIN_MAX_ATTEMPTS must be a positive integer.');
        }

        $credentials = $this->validated();
        $credentials['email'] = Str::lower($credentials['email']);
        $application = Application::fromOrigin($this->header('Origin'))?->getKey();
        $guard = Auth::guard('web');

        // The user row exists even for simultaneous first failures. Unlock takes the same lock first.
        $result = DB::transaction(function () use ($credentials, $guard, $application, $token, $maxAttempts) {
            $user = User::where('email', $credentials['email'])->lockForUpdate()->first();
            if (! $user) {
                // Spend a password hash even when there is no account.
                Hash::make(Str::random(32));

                return null;
            }

            $attempt = $user->loginAttempt()->firstOrNew();
            if ($attempt->locked_at) {
                UserEvent::record($user, 'LOGIN_FAILED', $this, application: $application, details: 'Account locked');

                return 'locked';
            }

            $valid = $guard->getProvider()->validateCredentials($user, $credentials);
            if (! $user->is_active) {
                UserEvent::record($user, 'LOGIN_FAILED', $this, application: $application, details: 'Account disabled');

                return null;
            }

            if (! $valid) {
                $attempt->failed_attempts++;
                if ($attempt->failed_attempts >= $maxAttempts) {
                    $attempt->locked_at = now();
                }
                $attempt->save();
                UserEvent::record($user, 'LOGIN_FAILED', $this, application: $application);
                if ($attempt->locked_at) {
                    UserEvent::record($user, 'LOGIN_LOCKED', $this, application: $application);

                    return 'locked';
                }

                return $maxAttempts - $attempt->failed_attempts;
            }

            if ($attempt->exists) {
                $attempt->resetFailures();
            }
            if (config('hashing.rehash_on_login', true)) {
                $guard->getProvider()->rehashPasswordIfRequired($user, $credentials);
            }
            UserEvent::record($user, 'LOGIN_SUCCESS', $this, $user->id, $application);

            if ($token) {
                return ['success' => true, 'user' => $user->only(['id', 'name', 'email']), 'token' => $user->createToken('api')->plainTextToken];
            }

            $guard->login($user, $this->boolean('remember'));

            return [];
        });

        // Commit the failure count and audit events before returning an error response.
        if ($result === 'locked') {
            event(new Lockout($this));

            throw new HttpResponseException(response()->json([
                'success' => false,
                'code' => 'login_locked',
                'attempts_remaining' => 0,
                'message' => 'Too many failed login attempts. Please contact an administrator.',
            ], 429));
        }

        if ($result === null || is_int($result)) {
            $message = $token ? 'The provided credentials are incorrect.' : __('auth.failed');
            if ($token && is_int($result)) {
                throw new HttpResponseException(response()->json([
                    'message' => $message,
                    'errors' => ['email' => [$message]],
                    'attempts_remaining' => $result,
                ], 422));
            }

            throw ValidationException::withMessages(['email' => [$message]]);
        }

        return $result;
    }
}
