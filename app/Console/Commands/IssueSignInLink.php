<?php

namespace App\Console\Commands;

use App\Auth\SignInLinks;
use App\Models\SignInLink;
use App\Models\User;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Str;

use function Laravel\Prompts\text;

class IssueSignInLink extends Command
{
    protected $signature = 'bathys:sign-in-link';

    protected $description = 'Create the account if there is none, then print a one-time sign-in link';

    public function handle(SignInLinks $links): int
    {
        $count = User::query()->count();

        if ($count > 1) {
            $this->error('More than one user exists. This command serves a single-user app, so it will not choose one.');

            return self::FAILURE;
        }

        if ($count === 0) {
            if (! $this->input->isInteractive()) {
                $this->error('No user exists yet, and there is no terminal to ask for a name and an email. Run this command in an interactive session.');

                return self::FAILURE;
            }

            $user = $this->createUser();
        } else {
            $user = User::query()->firstOrFail();
        }

        $url = $links->issue($user);
        $expiresAt = SignInLink::query()->where('user_id', $user->id)->value('expires_at');

        $this->line('');
        $this->line($url);
        $this->line('');
        $this->line('The link expires at '.$expiresAt->toDayDateTimeString().' ('.$expiresAt->timezoneName.').');
        $this->line('It works once. Open it, press the button, then register a passkey.');

        return self::SUCCESS;
    }

    private function createUser(): User
    {
        $name = text(
            label: 'Name',
            required: true,
            validate: fn (string $value) => trim($value) === '' ? 'The name cannot be blank.' : null,
        );

        $email = text(
            label: 'Email',
            required: true,
            validate: fn (string $value) => filter_var($value, FILTER_VALIDATE_EMAIL) === false
                ? 'Enter a valid email address.'
                : null,
        );

        // The password is random and never shown. Nobody signs in with it:
        // passkeys and one-time links are the only ways in.
        $user = new User([
            'name' => trim($name),
            'email' => trim($email),
            'password' => Hash::make(Str::random(64)),
        ]);

        // Email verification is off, but a later re-enable should not lock the account out.
        $user->forceFill(['email_verified_at' => now()])->save();

        return $user;
    }
}
