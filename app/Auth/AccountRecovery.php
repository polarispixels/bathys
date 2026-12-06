<?php

namespace App\Auth;

use App\Models\User;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

/**
 * Cuts off everything an earlier holder of an account could still use.
 *
 * Runs when a sign-in link is redeemed and when a passkey is deleted: both are
 * how the user recovers from a lost or stolen device.
 */
class AccountRecovery
{
    /**
     * Delete the user's other session rows and replace the remember token.
     *
     * Rows exist only with the database session driver; other drivers cannot be listed by user.
     */
    public function endOtherSessions(User $user, string $currentSessionId): void
    {
        if (config('session.driver') === 'database') {
            DB::table(config('session.table'))
                ->where('user_id', $user->getAuthIdentifier())
                ->where('id', '!=', $currentSessionId)
                ->delete();
        }

        $user->setRememberToken(Str::random(60));
        $user->save();
    }
}
