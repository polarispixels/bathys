<?php

use App\Auth\SignInLinks;
use App\Models\SignInLink;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\Hash;
use Tests\TestCase;

uses(TestCase::class, RefreshDatabase::class);

/** Pull the raw token out of the command's output. */
function tokenFromOutput(string $output): string
{
    preg_match('#/sign-in-link/([A-Za-z0-9]{64})#', $output, $m);

    return $m[1] ?? '';
}

it('creates the one account, asks for a name and an email, and prints a link', function () {
    $this->artisan('bathys:sign-in-link')
        ->expectsQuestion('Name', 'Reader One')
        ->expectsQuestion('Email', 'reader@example.com')
        ->expectsOutputToContain('/sign-in-link/')
        ->expectsOutputToContain('expires')
        ->expectsOutputToContain('works once')
        ->assertExitCode(0);

    $user = User::sole();
    expect($user->name)->toBe('Reader One')
        ->and($user->email)->toBe('reader@example.com')
        ->and($user->password)->not->toBe('')
        ->and(Hash::check('', $user->password))->toBeFalse()
        ->and(Hash::check('password', $user->password))->toBeFalse()
        ->and($user->email_verified_at)->not->toBeNull()
        ->and(SignInLink::where('user_id', $user->id)->count())->toBe(1);
});

it('asks nothing and issues a link for the one existing user', function () {
    $user = User::factory()->create();

    $this->artisan('bathys:sign-in-link')
        ->expectsOutputToContain('/sign-in-link/')
        ->assertExitCode(0);

    expect(User::count())->toBe(1)
        ->and(SignInLink::where('user_id', $user->id)->count())->toBe(1);
});

it('refuses when more than one user exists and creates no link', function () {
    User::factory()->count(2)->create();

    $this->artisan('bathys:sign-in-link')
        ->expectsOutputToContain('More than one user')
        ->assertExitCode(1);

    expect(SignInLink::count())->toBe(0);
});

// In a real terminal a bad answer re-asks (promptUntilValid loops). Under test
// the framework throws instead of looping, so we pin that the answer is
// rejected and nothing is created.
it('rejects a blank name or a bad email and creates nothing', function (string $name, string $email) {
    $command = $this->artisan('bathys:sign-in-link')->expectsQuestion('Name', $name);

    if (trim($name) !== '') {
        $command->expectsQuestion('Email', $email);
    }

    $command->assertExitCode(1);

    expect(User::count())->toBe(0)->and(SignInLink::count())->toBe(0);
})->with([
    'blank name' => ['   ', 'reader@example.com'],
    'bad email' => ['Reader One', 'not-an-email'],
]);

it('fails without a terminal when no user exists, and creates nothing', function () {
    $this->artisan('bathys:sign-in-link', ['--no-interaction' => true])
        ->assertExitCode(1);

    expect(User::count())->toBe(0)->and(SignInLink::count())->toBe(0);
});

it('prints a token that redeems, and stores only its hash', function () {
    $user = User::factory()->create();

    Artisan::call('bathys:sign-in-link');
    $token = tokenFromOutput(Artisan::output());

    expect($token)->toHaveLength(64)
        ->and(SignInLink::sole()->token_hash)->toBe(hash('sha256', $token))
        ->and(app(SignInLinks::class)->redeem($token)?->is($user))->toBeTrue();
});

it('accepts no argument or option that could carry a secret', function () {
    $definition = Artisan::all()['bathys:sign-in-link']->getDefinition();

    $custom = array_diff(array_keys($definition->getOptions()), [
        'help', 'quiet', 'verbose', 'version', 'ansi', 'no-ansi', 'no-interaction', 'env',
    ]);

    expect($definition->getArguments())->toBe([])->and($custom)->toBe([]);
});
