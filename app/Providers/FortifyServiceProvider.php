<?php

namespace App\Providers;

use App\Auth\AccountRecovery;
use App\Models\User;
use Illuminate\Cache\RateLimiting\Limit;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Event;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Support\ServiceProvider;
use Illuminate\Support\Str;
use Inertia\Inertia;
use Laravel\Fortify\Fortify;
use Laravel\Passkeys\Events\PasskeyDeleted;

class FortifyServiceProvider extends ServiceProvider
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
        $this->configureActions();
        $this->configureViews();
        $this->configureRateLimiting();
        $this->configureRecovery();
    }

    /**
     * Deleting a passkey is how the user cuts off a lost device, so every other
     * session ends and the remember token changes. The session that deleted it stays.
     */
    private function configureRecovery(): void
    {
        Event::listen(function (PasskeyDeleted $event): void {
            if ($event->user instanceof User) {
                app(AccountRecovery::class)->endOtherSessions($event->user, session()->getId());
            }
        });
    }

    /**
     * Close the password doors that Fortify registers whatever the features say.
     *
     * Fortify always registers POST /login and POST /user/confirm-password.
     * Features cannot turn them off, so both checks are told to fail for
     * everyone. Passkeys sign in (POST /passkeys/login) and confirm
     * (POST /passkeys/confirm) without touching either callback.
     */
    private function configureActions(): void
    {
        Fortify::authenticateUsing(fn () => null);
        Fortify::confirmPasswordsUsing(fn () => false);
    }

    /**
     * Configure Fortify views.
     */
    private function configureViews(): void
    {
        Fortify::loginView(fn (Request $request) => Inertia::render('auth/login', [
            'status' => $request->session()->get('status'),
        ]));

        Fortify::confirmPasswordView(fn () => Inertia::render('auth/confirm-password'));
    }

    /**
     * Configure rate limiting.
     */
    private function configureRateLimiting(): void
    {
        RateLimiter::for('login', function (Request $request) {
            $throttleKey = Str::transliterate(Str::lower($request->input(Fortify::username())).'|'.$request->ip());

            return Limit::perMinute(5)->by($throttleKey);
        });

        RateLimiter::for('sign-in-link', function (Request $request) {
            return Limit::perMinute(6)->by($request->ip());
        });

        RateLimiter::for('passkeys', function (Request $request) {
            // Never key on anything the client sends: a guest could change it to dodge the limit.
            return Limit::perMinute(10)->by($request->user()?->getAuthIdentifier() ?? $request->ip());
        });
    }
}
