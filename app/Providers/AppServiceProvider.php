<?php

namespace App\Providers;

use Carbon\CarbonImmutable;
use Carbon\CarbonInterval;
use Illuminate\Cache\RateLimiting\Limit;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Date;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\RateLimiter;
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

        // Passport's default is a year for both. There is no screen to cut off a
        // client yet, so a leaked access token should die within the hour. Clients
        // renew it on their own; one unused for 30 days asks for the passkey again.
        Passport::tokensExpireIn(CarbonInterval::hour());
        Passport::refreshTokensExpireIn(CarbonInterval::days(30));
    }

    /**
     * The API allows 120 requests a minute for each signed-in user. Authentication
     * runs before this limiter, so a guest never reaches it on /api.
     */
    protected function configureRateLimiting(): void
    {
        RateLimiter::for('api', fn (Request $request) => Limit::perMinute(120)->by((string) $request->user()->getAuthIdentifier()));

        // OAuth discovery is read often; registering a client creates a row, and
        // anyone may try, so each address gets five registrations an hour.
        RateLimiter::for('mcp-oauth', fn (Request $request) => $request->is('oauth/register')
            ? Limit::perHour(5)->by('register|'.$request->ip())
            : Limit::perMinute(60)->by('discovery|'.$request->ip()));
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
