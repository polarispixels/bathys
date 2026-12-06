<?php

namespace App\Http\Controllers\Auth;

use App\Auth\AccountRecovery;
use App\Auth\SignInLinks;
use App\Http\Controllers\Controller;
use Illuminate\Http\RedirectResponse;
use Illuminate\Support\Facades\Auth;
use Inertia\Inertia;
use Inertia\Response;

class SignInLinkController extends Controller
{
    /**
     * Show the page with its one button.
     *
     * Chat apps and mail scanners fetch links to preview them, so a GET must
     * never use the link up and never reveal whether the token is good.
     */
    public function show(string $token): Response
    {
        return Inertia::render('auth/sign-in-link', ['token' => $token]);
    }

    /**
     * Use the link up and sign in. Unknown, used, and expired tokens all get the same answer.
     */
    public function store(string $token, SignInLinks $links, AccountRecovery $recovery): RedirectResponse
    {
        $user = $links->redeem($token);

        if ($user === null) {
            return redirect()
                ->route('sign-in-link.show', ['token' => $token])
                ->withErrors(['token' => 'This sign-in link is no longer good. Ask for a new one.']);
        }

        Auth::login($user);
        session()->regenerate();
        session()->regenerateToken();

        // A link is the recovery path, for a lost or stolen device too. Everything
        // an earlier holder of this account could still use ends here.
        $recovery->endOtherSessions($user, session()->getId());

        // A fresh sign-in counts as a recent confirmation, so the user can
        // register a passkey even though they have none to confirm with yet.
        session()->put('auth.password_confirmed_at', time());

        return redirect()->route('security.edit');
    }
}
