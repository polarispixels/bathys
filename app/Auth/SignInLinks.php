<?php

namespace App\Auth;

use App\Models\SignInLink;
use App\Models\User;
use Illuminate\Support\Str;

/**
 * Issues and redeems one-time sign-in links.
 *
 * The raw token exists only in the URL this class returns. The database keeps
 * `hash('sha256', $token)`, so a leaked database cannot be used to sign in. A
 * 64-character random token has far too much entropy to guess, which is why a
 * fast hash is enough here (unlike a password).
 */
class SignInLinks
{
    public const LIFETIME_MINUTES = 15;

    /**
     * Issue a link for the user and return its full URL.
     *
     * Any earlier link for the same user is deleted, so only the newest works.
     */
    public function issue(User $user): string
    {
        $token = Str::random(64);

        SignInLink::query()->where('user_id', $user->id)->delete();

        SignInLink::query()->create([
            'user_id' => $user->id,
            'token_hash' => hash('sha256', $token),
            'expires_at' => now()->addMinutes(self::LIFETIME_MINUTES),
        ]);

        return route('sign-in-link.show', ['token' => $token]);
    }

    /**
     * Use the link up and return its user, or null if it is unknown, used, or expired.
     *
     * One conditional UPDATE does the check and the use together, so two
     * requests racing for the same token cannot both win: the database lets
     * exactly one of them change the row. There is no read before the write.
     *
     *     UPDATE sign_in_links SET used_at = ?, updated_at = ?
     *     WHERE token_hash = ? AND used_at IS NULL AND expires_at > ?
     */
    public function redeem(string $token): ?User
    {
        $now = now();
        $hash = hash('sha256', $token);

        $changed = SignInLink::query()
            ->where('token_hash', $hash)
            ->whereNull('used_at')
            ->where('expires_at', '>', $now)
            ->update(['used_at' => $now, 'updated_at' => $now]);

        if ($changed !== 1) {
            return null;
        }

        $userId = SignInLink::query()->where('token_hash', $hash)->value('user_id');

        return User::query()->whereKey($userId)->first();
    }
}
