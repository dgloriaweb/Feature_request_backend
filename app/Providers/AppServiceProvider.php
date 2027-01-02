<?php

namespace App\Providers;

use App\Auth\AccountUserProvider;
use App\Models\User;
use App\Models\UserEvent;
use Illuminate\Auth\Notifications\ResetPassword;
use Illuminate\Cache\RateLimiting\Limit;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Support\ServiceProvider;
use Laravel\Sanctum\Sanctum;

class AppServiceProvider extends ServiceProvider
{
    /**
     * Register any application services.
     */
    public function register(): void
    {
        //
    }

    /**
     * Bootstrap any application services.
     */
    public function boot(): void
    {
        Auth::provider('account-users', fn ($app, $config) => new AccountUserProvider($app['hash'], $config['model']));
        Sanctum::authenticateAccessTokensUsing(fn ($token, bool $valid) => $valid && $token->tokenable?->is_active);

        RateLimiter::for('password-login', fn (Request $request) => Limit::perMinute(20)->by($request->ip()));

        User::updated(function (User $user) {
            // Password login can upgrade a hash without changing the password.
            if ($user->wasChanged('password') && ! request()->is('login', 'api/login', 'api/auth')) {
                UserEvent::record($user, 'PASSWORD_CHANGED', actor: Auth::id());
            }
            if ($user->wasChanged('is_active')) {
                UserEvent::record($user, $user->is_active ? 'ACCOUNT_ENABLED' : 'ACCOUNT_DISABLED', actor: Auth::id());
            }
            if ($user->wasChanged(['name', 'email'])) {
                UserEvent::record($user, 'UPDATE', actor: Auth::id());
            }
        });

        $hasAdminMembership = function (User $user, ?int $applicationId = null): bool {
            $memberships = $user->members();
            if ($applicationId !== null) {
                $memberships->where('application_id', $applicationId);
            }

            return $memberships->whereHas('userGroup', fn ($group) => $group
                ->where(['user_group_id' => 1, 'code' => 'superuser'])
                ->orWhere(fn ($admin) => $admin->where('user_group_id', 2)->where('code', 'admins')))
                ->exists();
        };
        $isConfiguredAdmin = fn (User $user): bool => in_array(
            (string) $user->getKey(),
            config('auth.login_lockout.admin_ids'),
            true
        );
        $isAdmin = function (User $user, ?int $applicationId = null) use ($hasAdminMembership, $isConfiguredAdmin): bool {
            if (! $user->is_active) {
                return false;
            }

            return $isConfiguredAdmin($user) || $hasAdminMembership($user, $applicationId);
        };

        Gate::define('is-admin', fn (User $user): bool => $isAdmin($user));
        Gate::define('is-admin-for-application', fn (User $user, int $applicationId): bool => $isAdmin($user, $applicationId));

        if (empty(config('cors.allowed_origins')) && empty(config('cors.allowed_origins_patterns'))) {
            Log::error(
                'No CORS origins are configured. Set CORS_ALLOWED_ORIGINS or '
                .'CORS_ALLOWED_ORIGIN_PATTERNS in .env or the server environment.'
            );
        }

        ResetPassword::createUrlUsing(function (object $notifiable, string $token) {
            $frontend = rtrim(config()->string('app.frontend_url'), '/');
            $path = trim(config()->string('app.frontend_password_reset_path'), '/');
            $query = http_build_query(['email' => $notifiable->getEmailForPasswordReset()]);

            return "$frontend/$path/$token?$query";
        });
    }
}
