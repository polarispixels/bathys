<?php

use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Inertia\Testing\AssertableInertia as Assert;
use Tests\TestCase;

uses(TestCase::class, RefreshDatabase::class);

/*
 * Bathys signs in with a passkey and nothing else. These tests pin the
 * absence of every other way in, so a returning Fortify feature fails here.
 */
it('refuses a password sign-in even with the correct password', function () {
    $user = User::factory()->create();

    $this->post('/login', ['email' => $user->email, 'password' => 'password']);

    $this->assertGuest();
});

it('answers 404 for removed pages', function (string $uri) {
    $this->get($uri)->assertNotFound();
})->with([
    '/forgot-password',
    '/reset-password/x',
    '/register',
    '/two-factor-challenge',
    '/email/verify',
    '/dashboard',
]);

it('answers 404 or 405 for removed actions', function (string $method, string $uri) {
    $user = User::factory()->create();

    $status = $this->actingAs($user)->call($method, $uri)->getStatusCode();

    expect($status)->toBeIn([404, 405]);
})->with([
    ['POST', '/forgot-password'],
    ['POST', '/reset-password'],
    ['POST', '/register'],
    ['POST', '/two-factor-challenge'],
    ['PUT', '/settings/password'],
    ['DELETE', '/settings/profile'],
]);

it('renders the sign-in page without a password reset offer', function () {
    $this->get('/login')
        ->assertOk()
        ->assertInertia(fn (Assert $page) => $page
            ->component('auth/login')
            ->missing('canResetPassword'));
});

it('offers passkey sign-in options to a guest', function () {
    $this->get('/passkeys/login/options')->assertOk();
});

it('does not confirm a password, even the correct one', function () {
    $user = User::factory()->create();

    $this->actingAs($user)
        ->post('/user/confirm-password', ['password' => 'password'])
        ->assertSessionHasErrors('password')
        ->assertSessionMissing('auth.password_confirmed_at');
});

it('still offers passkey confirmation to a signed-in user', function () {
    $user = User::factory()->create();

    $this->actingAs($user)->get('/passkeys/confirm/options')->assertOk();
});

it('sends a signed-in user from the sign-in page to the shelf', function () {
    $user = User::factory()->create();

    $this->actingAs($user)->get('/login')->assertRedirect('/');
});

it('limits passkey sign-in attempts by address, however the credential id changes', function () {
    foreach (range(1, 10) as $attempt) {
        $this->postJson('/passkeys/login', ['credential' => ['id' => "guess-{$attempt}"]]);
    }

    $this->postJson('/passkeys/login', ['credential' => ['id' => 'guess-11']])->assertStatus(429);
});
