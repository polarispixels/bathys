<?php

namespace App\Providers;

use Carbon\CarbonImmutable;
use Illuminate\Cache\RateLimiting\Limit;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Date;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Support\Facades\Route;
use Illuminate\Support\ServiceProvider;
use Laravel\Passport\Passport;

class AppServiceProvider extends ServiceProvider
{
    /**
     * Register any application services.
     */
    public function register(): void
    {
        // Passport registers its routes while it boots, so this must be decided first.
        // Bathys has no use for the device flow (a code typed on another screen).
        Passport::$deviceCodeGrantEnabled = false;
    }

    /**
     * Bootstrap any application services.
     */
    public function boot(): void
    {
        $this->configureDefaults();
        $this->configureRateLimiting();
        $this->configureOAuth();
    }

    /**
     * AI clients sign in through OAuth. The approve screen is the one Laravel MCP ships.
     */
    protected function configureOAuth(): void
    {
        Passport::authorizationView(fn (array $parameters) => response()->view('mcp.authorize', $parameters));

        // Passport guards GET /oauth/authorize inside its controller. Putting the sign-in
        // check in front too keeps every route that is not public behind `auth`, and sends
        // a signed-out visitor to sign in (then back here) before anything else is decided.
        $this->app->booted(function (): void {
            Route::getRoutes()->getByName('passport.authorizations.authorize')?->middleware('auth:web');
        });
    }

    /**
     * The API allows 120 requests a minute for each signed-in user. Authentication
     * runs before this limiter, so a guest never reaches it on /api.
     */
    protected function configureRateLimiting(): void
    {
        RateLimiter::for('api', fn (Request $request) => Limit::perMinute(120)->by((string) $request->user()->getAuthIdentifier()));
    }

    /**
     * Configure default behaviors for production-ready applications.
     */
    protected function configureDefaults(): void
    {
        Date::use(CarbonImmutable::class);

        DB::prohibitDestructiveCommands(
            app()->isProduction(),
        );
    }
}
