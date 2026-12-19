<?php

namespace App\Providers;

use Illuminate\Support\Facades\Route;
use Illuminate\Support\ServiceProvider;
use Laravel\Passport\Passport;

final class OAuthServiceProvider extends ServiceProvider
{
    public function register(): void
    {
        Passport::ignoreRoutes();

        // Existing OAuth clients use auto-incrementing integer IDs.
        Passport::$clientUuids = false;
    }

    public function boot(): void
    {
        if (! config('oauth.enabled', false)) {
            return;
        }

        Passport::authorizationView('oauth.authorize');
        Passport::tokensCan(config('oauth.scopes', []));
        Passport::tokensExpireIn(now()->addMinutes(max(1, (int) config('oauth.access_token_ttl', 10080))));
        Passport::refreshTokensExpireIn(now()->addDays(max(1, (int) config('oauth.refresh_token_ttl_days', 30))));

        Route::middleware('mcp.enabled')->group(base_path('routes/oauth.php'));
    }
}
