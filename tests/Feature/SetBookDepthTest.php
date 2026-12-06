<?php

declare(strict_types=1);

use App\Models\BookRecord;
use App\Models\User;
use Bathys\Application\AddBook;
use Bathys\Application\SetDepth;
use Bathys\Domain\Book\Depth;
use Bathys\Domain\Book\Title;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

uses(TestCase::class, RefreshDatabase::class);

function setDepthTestBook(Depth $depth = Depth::NotYetRead): string
{
    $book = app(AddBook::class)->execute(Title::fromString('Walden'))->book();
    app(SetDepth::class)->execute($book->id(), $depth);

    return $book->id()->toString();
}

function setDepthTestStored(string $id): int
{
    return (int) BookRecord::query()->findOrFail($id)->depth;
}

it('stores each level and redirects to the book page', function (int $level) {
    $id = setDepthTestBook();

    $this->actingAs(User::factory()->create())
        ->put(route('books.depth.update', $id), ['depth' => $level])
        ->assertRedirect(route('books.show', $id));

    expect(setDepthTestStored($id))->toBe($level);
})->with([0, 1, 2, 3, 4, 5]);

it('lowers a depth', function () {
    $id = setDepthTestBook(Depth::ReadAnalytically);

    $this->actingAs(User::factory()->create())
        ->put(route('books.depth.update', $id), ['depth' => 1])
        ->assertRedirect(route('books.show', $id));

    expect(setDepthTestStored($id))->toBe(1);
});

it('accepts the same level again', function () {
    $id = setDepthTestBook(Depth::Skimmed);

    $this->actingAs(User::factory()->create())
        ->put(route('books.depth.update', $id), ['depth' => 1])
        ->assertRedirect(route('books.show', $id));

    expect(setDepthTestStored($id))->toBe(1);
});

it('accepts a numeric string from a form', function () {
    $id = setDepthTestBook();

    $this->actingAs(User::factory()->create())
        ->put(route('books.depth.update', $id), ['depth' => '3'])
        ->assertRedirect(route('books.show', $id));

    expect(setDepthTestStored($id))->toBe(3);
});

it('sends a guest to sign in and changes nothing', function () {
    $id = setDepthTestBook(Depth::Skimmed);

    $this->put(route('books.depth.update', $id), ['depth' => 4])
        ->assertRedirect(route('login'));

    expect(setDepthTestStored($id))->toBe(1);
});

it('refuses a bad value, keeps the stored depth, and flags the field', function (mixed $payload) {
    $id = setDepthTestBook(Depth::Skimmed);

    $this->actingAs(User::factory()->create())
        ->put(route('books.depth.update', $id), $payload)
        ->assertSessionHasErrors('depth');

    expect(setDepthTestStored($id))->toBe(1);
})->with([
    'too high' => [['depth' => 6]],
    'negative' => [['depth' => -1]],
    'decimal' => [['depth' => 2.5]],
    'word' => [['depth' => 'three']],
    'array' => [['depth' => []]],
    'missing' => [[]],
    'null' => [['depth' => null]],
    'true' => [['depth' => true]],
]);

it('answers 404 for an unknown book', function () {
    $this->actingAs(User::factory()->create())
        ->put('/books/0199a000-0000-7000-8000-000000000001/depth', ['depth' => 2])
        ->assertNotFound();
});

it('answers 404 for an id that is not a UUID', function () {
    $this->actingAs(User::factory()->create())
        ->put('/books/not-a-uuid/depth', ['depth' => 2])
        ->assertNotFound();
});

it('refuses a write that did not come from a Bathys page, even with a session, and changes nothing', function (array $headers) {
    // Laravel skips its forgery check when the environment is "testing". Without
    // this line the test would pass even if the check were removed.
    $this->app['env'] = 'local';
    $id = setDepthTestBook(Depth::Skimmed);

    $this->actingAs(User::factory()->create())
        ->put(route('books.depth.update', $id), ['depth' => 4], $headers)
        ->assertStatus(419);

    expect(setDepthTestStored($id))->toBe(1);
})->with([
    'another site' => [['Sec-Fetch-Site' => 'cross-site']],
    // Other polarispixels.com sites count as the same site, and must still be refused.
    'a sibling subdomain' => [['Sec-Fetch-Site' => 'same-site']],
    'no header and no token' => [[]],
]);

it('puts the route behind auth and a rate limit', function () {
    $route = app('router')->getRoutes()->getByName('books.depth.update');

    expect($route->gatherMiddleware())->toContain('auth', 'throttle:60,1');
});
