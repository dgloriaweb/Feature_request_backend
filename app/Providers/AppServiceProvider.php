<?php

namespace App\Providers;

use Illuminate\Auth\Notifications\ResetPassword;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\ServiceProvider;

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
        if (empty(config('cors.allowed_origins')) && empty(config('cors.allowed_origins_patterns'))) {
            Log::error(
                'No CORS origins are configured. Set CORS_ALLOWED_ORIGINS or '
                .'CORS_ALLOWED_ORIGIN_PATTERNS in .env or the server environment.'
            );
        }

        ResetPassword::createUrlUsing(function (object $notifiable, string $token) {
            return config('app.frontend_url')."/password-reset/$token?email={$notifiable->getEmailForPasswordReset()}";
        });
    }
}
