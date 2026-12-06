<?php

declare(strict_types=1);

use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

uses(TestCase::class, RefreshDatabase::class);

it('sends the three security headers on every kind of response', function (string $path, int $status) {
    $response = $this->get($path, ['Accept' => 'text/html'])->assertStatus($status);

    expect($response->headers->get('X-Content-Type-Options'))->toBe('nosniff')
        ->and($response->headers->get('X-Frame-Options'))->toBe('DENY')
        ->and($response->headers->get('Referrer-Policy'))->toBe('strict-origin-when-cross-origin');
})->with([
    'the shelf' => ['/', 200],
    'the sign-in page' => ['/login', 200],
    'the docs' => ['/docs', 200],
    'a 404' => ['/nothing-here', 404],
    'an API 401' => ['/api/books', 401],
]);

it('sends the headers on a response that earlier global middleware produced', function () {
    // The post-size check runs before the app's own middleware and refuses this request with a 413.
    $response = $this->call('POST', '/', server: ['CONTENT_LENGTH' => 999_999_999])->assertStatus(413);

    expect($response->headers->get('X-Content-Type-Options'))->toBe('nosniff')
        ->and($response->headers->get('X-Frame-Options'))->toBe('DENY');
});
