<?php

use App\Auth\SignInLinks;
use App\Models\SignInLink;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Inertia\Testing\AssertableInertia as Assert;
use Tests\TestCase;

uses(TestCase::class, RefreshDatabase::class);

/** Issue a link and return its raw token (the last URL segment). */
function issueToken(User $user): string
{
    return basename(app(SignInLinks::class)->issue($user));
}

const NO_LONGER_GOOD = 'This sign-in link is no longer good. Ask for a new one.';

it('shows the page on GET without signing in or using the link up', function () {
    $user = User::factory()->create();
    $token = issueToken($user);

    $this->get(route('sign-in-link.show', $token))
        ->assertOk()
        ->assertInertia(fn (Assert $page) => $page
            ->component('auth/sign-in-link')
            ->where('token', $token)
            ->has('errors'));

    $this->assertGuest();
    expect(SignInLink::first()->used_at)->toBeNull();
});

it('signs in on POST, uses the link up, confirms the session, and lands on security settings', function () {
    $user = User::factory()->create();
    $token = issueToken($user);

    $this->post(route('sign-in-link.store', $token))
        ->assertRedirect(route('security.edit'))
        ->assertSessionHas('auth.password_confirmed_at');

    $this->assertAuthenticatedAs($user);
    expect(SignInLink::first()->used_at)->not->toBeNull();
});

it('refuses a second POST of the same token', function () {
    $user = User::factory()->create();
    $token = issueToken($user);

    $this->post(route('sign-in-link.store', $token));
    auth()->logout();
    $this->flushSession();

    $this->post(route('sign-in-link.store', $token))
        ->assertRedirect(route('sign-in-link.show', $token))
        ->assertSessionHasErrors(['token' => NO_LONGER_GOOD]);

    $this->assertGuest();
});

it('refuses an expired link', function () {
    $user = User::factory()->create();
    $token = issueToken($user);

    $this->travel(16)->minutes();

    $this->post(route('sign-in-link.store', $token))
        ->assertSessionHasErrors(['token' => NO_LONGER_GOOD]);

    $this->assertGuest();
});

it('answers an unknown token exactly as it answers a used one', function () {
    $user = User::factory()->create();
    $used = issueToken($user);
    $this->post(route('sign-in-link.store', $used));
    $this->flushSession();
    auth()->logout();

    $unknown = str_repeat('a', 64);

    $usedResponse = $this->post(route('sign-in-link.store', $used));
    $unknownResponse = $this->post(route('sign-in-link.store', $unknown));

    expect($unknownResponse->getStatusCode())->toBe($usedResponse->getStatusCode());
    $unknownResponse->assertSessionHasErrors(['token' => NO_LONGER_GOOD]);
    $usedResponse->assertSessionHasErrors(['token' => NO_LONGER_GOOD]);
});

it('kills the earlier link when a new one is issued', function () {
    $user = User::factory()->create();
    $first = issueToken($user);
    $second = issueToken($user);

    expect(SignInLink::count())->toBe(1);

    $this->post(route('sign-in-link.store', $first))
        ->assertSessionHasErrors('token');
    $this->assertGuest();

    $this->post(route('sign-in-link.store', $second));
    $this->assertAuthenticatedAs($user);
});

it('stores only a hash of the token', function () {
    $user = User::factory()->create();
    $token = issueToken($user);

    $row = SignInLink::first();
    expect($row->token_hash)->toBe(hash('sha256', $token))
        ->and($row->token_hash)->not->toBe($token);

    $everything = json_encode(DB::table('sign_in_links')->get()->all());
    expect($everything)->not->toContain($token);
});

it('redeems once: the second call returns null', function () {
    $user = User::factory()->create();
    $token = issueToken($user);
    $links = app(SignInLinks::class);

    expect($links->redeem($token)?->is($user))->toBeTrue()
        ->and($links->redeem($token))->toBeNull();
});

it('does not redeem a token that was never issued', function () {
    expect(app(SignInLinks::class)->redeem(str_repeat('b', 64)))->toBeNull();
});

it('gives a signed-in visitor a new session id when they redeem a link', function () {
    $user = User::factory()->create();
    $token = issueToken($user);

    $this->actingAs($user)->startSession();
    $before = session()->getId();

    $this->post(route('sign-in-link.store', $token))
        ->assertRedirect(route('security.edit'));

    expect(session()->getId())->not->toBe($before);
});

it('treats redeeming a link as recovery: other sessions end, the remember token and CSRF token change', function () {
    config(['session.driver' => 'database']);
    $user = User::factory()->create(['remember_token' => 'old-remember-token']);
    $token = issueToken($user);

    $table = config('session.table');
    DB::table($table)->insert([
        'id' => 'stolen-session', 'user_id' => $user->id, 'ip_address' => '203.0.113.9',
        'user_agent' => 'thief', 'payload' => '', 'last_activity' => time(),
    ]);
    DB::table($table)->insert([
        'id' => 'someone-else', 'user_id' => User::factory()->create()->id, 'ip_address' => '203.0.113.10',
        'user_agent' => 'other', 'payload' => '', 'last_activity' => time(),
    ]);

    $this->startSession();
    $csrfBefore = csrf_token();

    $this->post(route('sign-in-link.store', $token))->assertRedirect(route('security.edit'));

    expect(DB::table($table)->where('id', 'stolen-session')->exists())->toBeFalse()
        ->and(DB::table($table)->where('id', 'someone-else')->exists())->toBeTrue()
        ->and($user->fresh()->remember_token)->not->toBe('old-remember-token')
        ->and(session()->token())->not->toBe($csrfBefore);
});

it('answers 404 for a malformed token', function (string $token) {
    $this->get("/sign-in-link/{$token}")->assertNotFound();
    $this->post("/sign-in-link/{$token}")->assertNotFound();
})->with([
    'too short' => fn () => str_repeat('a', 63),
    'too long' => fn () => str_repeat('a', 65),
    'bad characters' => fn () => str_repeat('a', 63).'-',
]);

it('throttles the seventh request in a minute', function () {
    $token = str_repeat('c', 64);

    foreach (range(1, 6) as $ignored) {
        $this->post(route('sign-in-link.store', $token))->assertRedirect();
    }

    $this->post(route('sign-in-link.store', $token))->assertStatus(429);
});
