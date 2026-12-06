<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Carbon;

/**
 * A one-time sign-in link, stored as a hash of its token.
 *
 * This is an ordinary Eloquent model with no `Record` suffix: the suffix
 * exists to avoid two classes with the same name (see `BookRecord`), and there
 * is no domain class called SignInLink. Authentication is an adapter concern,
 * so nothing in `core/` knows about it.
 *
 * @property int $id
 * @property int $user_id
 * @property string $token_hash
 * @property Carbon $expires_at
 * @property Carbon|null $used_at
 */
class SignInLink extends Model
{
    protected $guarded = [];

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'expires_at' => 'datetime',
            'used_at' => 'datetime',
        ];
    }
}
