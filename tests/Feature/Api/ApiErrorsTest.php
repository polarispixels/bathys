<?php

declare(strict_types=1);

use App\Models\BookRecord;
use App\Models\User;
use Bathys\Domain\Book\Book;
use Bathys\Domain\Book\BookId;
use Bathys\Ports\BookRepository;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\Exceptions\PostTooLargeException;
use Illuminate\Session\TokenMismatchException;
use Illuminate\Support\Facades\Exceptions;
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
    $this->get('/settings/profile')->assertRedirect('/login');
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
    Contract::assertResponseMatches($response, 'showBook');
});

it('does not report routine refusals to the log, but still reports a real failure', function () use ($apiErrorsId) {
    Exceptions::fake();
    $this->actingAs(User::factory()->create());

    $this->getJson("/api/books/{$apiErrorsId}")->assertNotFound();
    $this->postJson('/api/categories', ['data' => ['type' => 'categories', 'attributes' => ['name' => 'Nature']]]);
    $this->postJson('/api/categories', ['data' => ['type' => 'categories', 'attributes' => ['name' => 'Nature']]])->assertStatus(409);
    $this->postJson('/api/categories', ['data' => ['type' => 'categories', 'attributes' => ['name' => '']]])->assertStatus(422);

    Exceptions::assertNothingReported();

    $this->app->bind(BookRepository::class, fn () => throw new RuntimeException('boom'));
    $this->getJson("/api/books/{$apiErrorsId}")->assertStatus(500);

    Exceptions::assertReported(RuntimeException::class);
});

it('has exactly ten API routes, each behind the web group and auth', function () {
    $routes = collect(Route::getRoutes()->getRoutes())
        ->filter(fn ($route) => str_starts_with((string) $route->getName(), 'api.'));

    expect($routes)->toHaveCount(10);

    foreach ($routes as $route) {
        expect($route->gatherMiddleware())->toContain('web', 'auth');
    }
});

it('refuses a cross-site write to /api even with a session, and creates nothing', function () {
    // Laravel skips its forgery check when the environment is "testing". Without
    // this line the test would pass even if the check were removed.
    $this->app['env'] = 'local';
    $this->actingAs(User::factory()->create());
    $before = BookRecord::query()->count();

    $response = $this->call('POST', '/api/books', [], [], [], [
        'CONTENT_TYPE' => 'application/vnd.api+json',
        'HTTP_ACCEPT' => 'application/vnd.api+json',
        'HTTP_SEC_FETCH_SITE' => 'cross-site',
    ], json_encode(['data' => ['type' => 'books', 'attributes' => ['title' => 'Forged']]]));

    $response->assertStatus(401);
    expect($response->json('errors.0.code'))->toBe('unauthenticated')
        ->and(BookRecord::query()->count())->toBe($before);
    Contract::assertResponseMatches($response, 'addBook');
});

it('answers the 121st request in a minute with 429 rate_limited, a Retry-After, and the contract shape', function () {
    $this->actingAs(User::factory()->create());

    for ($i = 1; $i <= 120; $i++) {
        $this->getJson('/api/depth-levels')->assertOk();
    }

    $response = $this->getJson('/api/depth-levels')->assertStatus(429);

    expect($response->json('errors.0.code'))->toBe('rate_limited')
        ->and((int) $response->headers->get('Retry-After'))->toBeGreaterThan(0)
        ->and((int) $response->headers->get('Retry-After'))->toBeLessThanOrEqual(60);
    Contract::assertResponseMatches($response, 'listDepthLevels');
});

it('counts the limit for each signed-in user separately', function () {
    $this->actingAs(User::factory()->create());
    for ($i = 1; $i <= 121; $i++) {
        $this->getJson('/api/depth-levels');
    }

    $this->actingAs(User::factory()->create())->getJson('/api/depth-levels')->assertOk();
});

it('renders a status the contract does not name as an error document, not a 500', function () {
    $this->actingAs(User::factory()->create());
    Route::middleware('web')->post('/api/_too_large', fn () => throw new PostTooLargeException);

    $response = $this->postJson('/api/_too_large')->assertStatus(413);

    expect($response->headers->get('Content-Type'))->toBe('application/vnd.api+json')
        ->and($response->json('errors.0.status'))->toBe('413')
        ->and($response->json('errors.0.code'))->toBe('request_refused');
    Contract::assertMatchesSchema($response->json(), 'ErrorDocument');
});

it('answers a forbidden action with the request_refused code', function () {
    $this->actingAs(User::factory()->create());
    Route::middleware('web')->post('/api/_forbidden', fn () => abort(403));

    $response = $this->postJson('/api/_forbidden')->assertForbidden();

    expect($response->json('errors.0.code'))->toBe('request_refused');
    Contract::assertMatchesSchema($response->json(), 'ErrorDocument');
});
