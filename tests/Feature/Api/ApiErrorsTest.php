<?php

declare(strict_types=1);

use App\Models\User;
use Bathys\Domain\Book\Book;
use Bathys\Domain\Book\BookId;
use Bathys\Ports\BookRepository;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Session\TokenMismatchException;
use Illuminate\Support\Facades\Route;
use Tests\Support\Contract;
use Tests\TestCase;

uses(TestCase::class, RefreshDatabase::class);

$apiErrorsId = '0199a000-0000-7000-8000-000000000001';

it('answers 401 as an error document on every route without a session', function (string $method, string $path, string $operationId) {
    // Whatever Accept header it sends: a browser would send text/html, and must still not be redirected.
    foreach (['application/vnd.api+json', 'text/html', '*/*'] as $accept) {
        $response = $this->call($method, $path, server: ['HTTP_ACCEPT' => $accept]);

        $response->assertStatus(401);
        expect($response->headers->has('Location'))->toBeFalse()
            ->and($response->json('errors.0.code'))->toBe('unauthenticated');
        Contract::assertResponseMatches($response, $operationId);
    }
})->with(function () use ($apiErrorsId) {
    return [
        'listBooks' => ['GET', '/api/books', 'listBooks'],
        'addBook' => ['POST', '/api/books', 'addBook'],
        'showBook' => ['GET', "/api/books/{$apiErrorsId}", 'showBook'],
        'changeBook' => ['PATCH', "/api/books/{$apiErrorsId}", 'changeBook'],
        'removeBook' => ['DELETE', "/api/books/{$apiErrorsId}", 'removeBook'],
        'listCategories' => ['GET', '/api/categories', 'listCategories'],
        'addCategory' => ['POST', '/api/categories', 'addCategory'],
        'renameCategory' => ['PATCH', "/api/categories/{$apiErrorsId}", 'renameCategory'],
        'removeCategory' => ['DELETE', "/api/categories/{$apiErrorsId}", 'removeCategory'],
        'listDepthLevels' => ['GET', '/api/depth-levels', 'listDepthLevels'],
    ];
});

it('answers an unknown path under /api with a 404 error document', function () {
    $this->actingAs(User::factory()->create());

    $response = $this->getJson('/api/shelves')->assertNotFound();

    expect($response->json('errors.0.code'))->toBe('not_found')
        ->and($response->headers->get('Content-Type'))->toBe('application/vnd.api+json');
});

it('keeps the web UI answering as before', function () {
    $this->get('/dashboard')->assertRedirect('/login');
});

it('answers a failed forgery check on /api as 401', function () {
    $this->actingAs(User::factory()->create());
    Route::middleware('web')->get('/api/_forged', fn () => throw new TokenMismatchException('CSRF token mismatch.'));

    $response = $this->getJson('/api/_forged')->assertStatus(401);

    expect($response->json('errors.0.code'))->toBe('unauthenticated');
    Contract::assertResponseMatches($response, 'listBooks');
});

it('hides the details of an unexpected failure, even with debug on', function () use ($apiErrorsId) {
    config(['app.debug' => true]);
    $this->actingAs(User::factory()->create());
    // A repository that fails with a message full of things that must never reach a client.
    $this->app->bind(BookRepository::class, fn () => new class implements BookRepository
    {
        public function save(Book $book): void {}

        public function find(BookId $id): ?Book
        {
            throw new RuntimeException('secret /home/forge path');
        }

        public function remove(BookId $id): void {}

        public function all(): array
        {
            return [];
        }
    });

    $response = $this->getJson("/api/books/{$apiErrorsId}")->assertStatus(500);
    $body = (string) $response->getContent();

    expect($response->headers->get('Content-Type'))->toBe('application/vnd.api+json')
        ->and($response->json('errors.0.status'))->toBe('500');
    foreach (['secret', 'RuntimeException', 'trace', 'file', '/home'] as $leak) {
        expect($body)->not->toContain($leak);
    }
    // The contract lists no 500, so there is nothing to assert it against.
});
