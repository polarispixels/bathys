<?php

declare(strict_types=1);

use App\Adapters\Enrichment\OpenLibraryCovers;
use Bathys\Domain\Book\Author;
use Bathys\Domain\Book\BookId;
use Bathys\Domain\Book\Isbn;
use Bathys\Domain\Book\Title;
use Illuminate\Http\Client\Request;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Storage;
use Tests\TestCase;

uses(TestCase::class);

const COVER_BOOK_ID = '0198d6a2-1111-7000-8000-000000000001';

function jpeg(int $size = 200): string
{
    return "\xFF\xD8\xFF\xE0".str_repeat('x', $size);
}

function coversAdapter(string $contact = 'owner@example.test'): OpenLibraryCovers
{
    return new OpenLibraryCovers($contact, 'https://bathys.test/', '1.2.3');
}

/** @param  list<array<string, mixed>>  $docs */
function fakeOpenLibrary(array $docs, mixed $cover = null): void
{
    Http::fake([
        'openlibrary.org/search.json*' => Http::response(['docs' => $docs]),
        'covers.openlibrary.org/*' => $cover ?? Http::response(jpeg(), 200),
    ]);
}

function lookUp(?Isbn $isbn = null, array $authors = ['Richard Rumelt'], string $title = 'Good Strategy Bad Strategy'): mixed
{
    return coversAdapter()->coverFor(
        BookId::fromString(COVER_BOOK_ID),
        Title::fromString($title),
        array_map(Author::fromString(...), $authors),
        $isbn,
    );
}

function goodDoc(array $overrides = []): array
{
    return array_merge([
        'title' => 'Good Strategy  Bad Strategy',
        'author_name' => ['richard rumelt'],
        'cover_i' => 42,
        'isbn' => ['not-an-isbn', '0307886239', '9780307886231'],
    ], $overrides);
}

beforeEach(fn () => Storage::fake('public'));

it('stores the cover and returns its address and an ISBN', function () {
    fakeOpenLibrary([goodDoc()]);

    $found = lookUp();

    expect($found->coverUrl->toString())->toBe('https://bathys.test/storage/covers/'.COVER_BOOK_ID.'.jpg')
        ->and($found->isbn->toString())->toBe('9780307886231');
    Storage::disk('public')->assertExists('covers/'.COVER_BOOK_ID.'.jpg');
    Http::assertSent(fn (Request $request) => str_starts_with($request->url(), 'https://openlibrary.org/search.json')
        && $request['author'] === 'Richard Rumelt'
        && $request->hasHeader('User-Agent', 'Bathys/1.2.3 (owner@example.test)'));
    Http::assertSent(fn (Request $request) => $request->url() === 'https://covers.openlibrary.org/b/id/42-L.jpg?default=false');
});

it('returns no ISBN when the book already has one', function () {
    fakeOpenLibrary([goodDoc()]);

    $found = lookUp(Isbn::fromString('9780307886231'));

    expect($found->coverUrl)->not->toBeNull()
        ->and($found->isbn)->toBeNull();
});

it('skips a doc without a cover and takes the next match', function () {
    fakeOpenLibrary([goodDoc(['cover_i' => null]), goodDoc(['cover_i' => 7])]);

    lookUp();

    Http::assertSent(fn (Request $request) => str_contains($request->url(), '/b/id/7-L.jpg'));
});

it('returns null and stores nothing when no result matches', function (array $docs) {
    fakeOpenLibrary($docs);

    expect(lookUp())->toBeNull();
    expect(Storage::disk('public')->allFiles())->toBe([]);
})->with([
    'title mismatch' => [[['title' => 'Another Book', 'author_name' => ['Richard Rumelt'], 'cover_i' => 1]]],
    'author mismatch' => [[['title' => 'Good Strategy Bad Strategy', 'author_name' => ['Someone Else'], 'cover_i' => 1]]],
    'no results' => [[]],
]);

it('returns null and stores nothing when the cover is unusable', function (mixed $cover) {
    fakeOpenLibrary([goodDoc()], $cover);

    expect(lookUp())->toBeNull();
    expect(Storage::disk('public')->allFiles())->toBe([]);
})->with([
    'missing cover' => fn () => Http::response('', 404),
    'not a jpeg' => fn () => Http::response('<html>nope</html>', 200),
    'over 2 MB' => fn () => Http::response(jpeg(2 * 1024 * 1024), 200),
]);

it('returns null when the search request fails', function () {
    Http::fake(['openlibrary.org/*' => Http::response('', 500)]);

    expect(lookUp())->toBeNull();
});

it('makes no request when no contact is configured', function () {
    Http::fake();

    $found = (new OpenLibraryCovers('', 'https://bathys.test', '1.2.3'))->coverFor(
        BookId::fromString(COVER_BOOK_ID), Title::fromString('X'), [], null,
    );

    expect($found)->toBeNull();
    Http::assertNothingSent();
});
