<?php

declare(strict_types=1);

use App\Adapters\Enrichment\OpenLibraryCovers;
use Bathys\Domain\Book\Author;
use Bathys\Domain\Book\BookId;
use Bathys\Domain\Book\CoverUrl;
use Bathys\Domain\Book\Isbn;
use Bathys\Domain\Book\Title;
use Illuminate\Http\Client\ConnectionException;
use Illuminate\Http\Client\Request;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Log;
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
function fakeOpenLibrary(array $docs, mixed $cover = null, mixed $edition = null): void
{
    Http::fake([
        'openlibrary.org/search.json*' => Http::response(['docs' => $docs]),
        'openlibrary.org/books/*' => $edition ?? Http::response(['isbn_10' => ['0307886239'], 'isbn_13' => ['bad', '9780307886231']]),
        'covers.openlibrary.org/*' => $cover ?? Http::response(jpeg(), 200),
    ]);
}

function lookUp(array $authors = ['Richard Rumelt'], string $title = 'Good Strategy Bad Strategy', bool $wantCover = true): mixed
{
    return coversAdapter()->coverFor(
        BookId::fromString(COVER_BOOK_ID),
        Title::fromString($title),
        array_map(Author::fromString(...), $authors),
        $wantCover,
    );
}

function goodDoc(array $overrides = []): array
{
    return array_merge([
        'title' => 'Good Strategy  Bad Strategy',
        'author_name' => ['richard rumelt'],
        'cover_i' => 42,
        'cover_edition_key' => 'OL123M',
        'isbn' => ['9780306406157'],
    ], $overrides);
}

beforeEach(fn () => Storage::fake('public'));

/** The content-addressed file name for the bytes the fakes serve. */
function coverPath(?string $bytes = null): string
{
    return 'covers/'.COVER_BOOK_ID.'-'.substr(hash('sha256', $bytes ?? jpeg()), 0, 12).'.jpg';
}

it('stores the cover and returns its address and an ISBN', function () {
    fakeOpenLibrary([goodDoc()]);

    $found = lookUp();

    expect($found->coverUrl->toString())->toBe('https://bathys.test/storage/'.coverPath())
        ->and($found->isbn->toString())->toBe('9780307886231');
    Storage::disk('public')->assertExists(coverPath());
    Http::assertSent(fn (Request $request) => str_starts_with($request->url(), 'https://openlibrary.org/search.json')
        && $request['author'] === 'Richard Rumelt'
        && $request->hasHeader('User-Agent', 'Bathys/1.2.3 (owner@example.test)'));
    Http::assertSent(fn (Request $request) => $request->url() === 'https://covers.openlibrary.org/b/id/42-L.jpg?default=false');
    Http::assertSent(fn (Request $request) => $request->url() === 'https://openlibrary.org/books/OL123M.json');
});

it('takes the ISBN from the cover edition, never from the search result list', function () {
    fakeOpenLibrary([goodDoc()], edition: Http::response(['isbn_10' => ['0307886239']]));

    expect(lookUp()->isbn->toString())->toBe('9780307886231');
});

it('returns the cover without an ISBN when the edition cannot be fetched', function (mixed $edition) {
    fakeOpenLibrary([goodDoc()], edition: $edition);

    $found = lookUp();

    expect($found->coverUrl)->not->toBeNull()
        ->and($found->isbn)->toBeNull();
})->with([
    'server error' => fn () => Http::response('', 500),
    'no ISBNs' => fn () => Http::response(['title' => 'x']),
    'connection failure' => fn () => fn () => throw new ConnectionException('down'),
]);

it('does not fetch an edition for an unsafe key', function (mixed $key) {
    fakeOpenLibrary([goodDoc(['cover_edition_key' => $key])]);

    expect(lookUp()->isbn)->toBeNull();
    Http::assertNotSent(fn (Request $request) => str_contains($request->url(), '/books/'));
})->with(['path trick' => '../authors/OL1A', 'wrong shape' => 'OL12W', 'missing' => null]);

it('makes no request for a book without authors', function () {
    Http::fake();

    expect(lookUp(authors: []))->toBeNull();
    Http::assertNothingSent();
});

it('looks up only the ISBN when no cover is wanted', function () {
    fakeOpenLibrary([goodDoc()]);

    $found = lookUp(wantCover: false);

    expect($found->coverUrl)->toBeNull()
        ->and($found->isbn->toString())->toBe('9780307886231');
    Http::assertNotSent(fn (Request $request) => str_contains($request->url(), 'covers.openlibrary.org'));
    expect(Storage::disk('public')->allFiles())->toBe([]);
});

it('rejects an oversize cover by Content-Length or by the bytes actually read', function (array $headers) {
    fakeOpenLibrary([goodDoc()], Http::response(jpeg(2 * 1024 * 1024 + 10), 200, $headers));

    expect(lookUp())->toBeNull();
    expect(Storage::disk('public')->allFiles())->toBe([]);
})->with([
    'declared' => [['Content-Length' => (string) (3 * 1024 * 1024)]],
    'undeclared' => [[]],
    'lying' => [['Content-Length' => '10']],
]);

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
    'redirect' => fn () => Http::response('', 302, ['Location' => 'http://internal.test/x.jpg']),
]);

it('returns null when the search request fails', function () {
    Http::fake(['openlibrary.org/*' => Http::response('', 500)]);

    expect(lookUp())->toBeNull();
});

it('makes no request when no contact is configured', function () {
    Http::fake();

    $found = (new OpenLibraryCovers('', 'https://bathys.test', '1.2.3'))->coverFor(
        BookId::fromString(COVER_BOOK_ID), Title::fromString('X'), [],
    );

    expect($found)->toBeNull();
    Http::assertNothingSent();
});

it('gives the slow search request room to answer', function () {
    // Regression: on December 8, 2026 Open Library's search took 9.6 s from the
    // server, and a 10 s limit turned every lookup into a ConnectionException.
    expect(OpenLibraryCovers::SEARCH_TIMEOUT_SECONDS)->toBeGreaterThanOrEqual(30)
        ->and(OpenLibraryCovers::TIMEOUT_SECONDS)->toBeLessThan(OpenLibraryCovers::SEARCH_TIMEOUT_SECONDS);
});

const ARCHIVE_ZIP = 'https://archive.org/download/l_covers_0012/l_covers_0012_53.zip/0012539702-L.jpg';
const ARCHIVE_STORAGE = 'https://ia800100.us.archive.org/zipview.php?zip=/12/items/l_covers_0012/l_covers_0012_53.zip';

function fakeCoverChain(array $coverResponses): void
{
    Http::fake([
        'openlibrary.org/search.json*' => Http::response(['docs' => [goodDoc()]]),
        'openlibrary.org/books/*' => Http::response(['isbn_13' => ['9780307886231']]),
        'https://covers.openlibrary.org/*' => $coverResponses[0],
        ARCHIVE_ZIP => $coverResponses[1] ?? Http::response('', 500),
        ARCHIVE_STORAGE => $coverResponses[2] ?? Http::response('', 500),
        'https://a.archive.org/*' => $coverResponses[3] ?? Http::response('', 500),
        '*' => Http::response('unexpected', 500),
    ]);
}

it('follows redirects to archive.org and stores the cover', function () {
    fakeCoverChain([
        Http::response('', 302, ['Location' => ARCHIVE_ZIP]),
        Http::response('', 302, ['Location' => ARCHIVE_STORAGE]),
        Http::response(jpeg(), 200),
    ]);

    expect(lookUp()->coverUrl->toString())->toBe('https://bathys.test/storage/'.coverPath());
    Storage::disk('public')->assertExists(coverPath());
    Http::assertSent(fn (Request $request) => $request->url() === ARCHIVE_STORAGE
        && $request->hasHeader('User-Agent', 'Bathys/1.2.3 (owner@example.test)'));
});

it('refuses a redirect to a host that is not allowed, and logs why', function (string $location) {
    Log::spy();
    fakeCoverChain([Http::response('', 302, ['Location' => $location])]);

    expect(lookUp())->toBeNull();
    expect(Storage::disk('public')->allFiles())->toBe([]);
    Http::assertNotSent(fn (Request $request) => str_contains($request->url(), 'evil.example')
        || str_starts_with($request->url(), 'http://')
        || str_contains($request->url(), 'notarchive.org')
        || str_contains($request->url(), 'user@'));
    Log::shouldHaveReceived('info')->withArgs(fn (string $message, array $context) => ($context['book'] ?? null) === COVER_BOOK_ID
        && isset($context['reason'])
        && ! str_contains(json_encode($context), 'owner@example.test'))->once();
})->with([
    'other host' => 'https://evil.example/x.jpg',
    'plain http' => 'http://archive.org/x.jpg',
    'lookalike host' => 'https://notarchive.org/x.jpg',
    'user info' => 'https://user@archive.org/x.jpg',
    'relative' => '/x.jpg',
]);

it('refuses a fourth redirect', function () {
    Log::spy();
    fakeCoverChain([
        Http::response('', 302, ['Location' => ARCHIVE_ZIP]),
        Http::response('', 302, ['Location' => ARCHIVE_STORAGE]),
        Http::response('', 302, ['Location' => 'https://a.archive.org/third']),
        Http::response('', 302, ['Location' => 'https://a.archive.org/fourth']),
    ]);

    expect(lookUp())->toBeNull();
    expect(Storage::disk('public')->allFiles())->toBe([]);
    Log::shouldHaveReceived('info')->withArgs(fn (string $message, array $context) => ($context['reason'] ?? null) === 'too many redirects')->once();
});

it('refuses an oversize body after a redirect', function () {
    fakeCoverChain([
        Http::response('', 302, ['Location' => ARCHIVE_ZIP]),
        Http::response(jpeg(2 * 1024 * 1024 + 10), 200),
    ]);

    expect(lookUp())->toBeNull();
    expect(Storage::disk('public')->allFiles())->toBe([]);
});

const ISBN_COVER = 'https://covers.openlibrary.org/b/isbn/9780451205360-L.jpg?default=false';

function coverForIsbn(string $isbn = '9780451205360', string $contact = 'owner@example.test'): ?CoverUrl
{
    return (new OpenLibraryCovers($contact, 'https://bathys.test/', '1.2.3'))
        ->coverForIsbn(BookId::fromString(COVER_BOOK_ID), Isbn::fromString($isbn));
}

it('downloads the cover for an ISBN and stores it under a content-addressed name', function () {
    Http::fake(['covers.openlibrary.org/*' => Http::response(jpeg(), 200)]);

    $url = coverForIsbn();

    expect($url->toString())->toBe('https://bathys.test/storage/'.coverPath());
    Storage::disk('public')->assertExists(coverPath());
    Http::assertSent(fn (Request $request) => $request->url() === ISBN_COVER
        && $request->hasHeader('User-Agent', 'Bathys/1.2.3 (owner@example.test)'));
    Http::assertNotSent(fn (Request $request) => str_contains($request->url(), 'search.json'));
});

it('gives a different cover a different address, so browsers do not show the old one', function () {
    Http::fake(['covers.openlibrary.org/*' => Http::sequence()->push(jpeg(200))->push(jpeg(300))]);

    expect(coverForIsbn()->toString())->not->toBe(coverForIsbn()->toString());
});

it('follows the archive.org redirect path for an ISBN cover', function () {
    Http::fake([
        ISBN_COVER => Http::response('', 302, ['Location' => ARCHIVE_ZIP]),
        ARCHIVE_ZIP => Http::response('', 302, ['Location' => ARCHIVE_STORAGE]),
        ARCHIVE_STORAGE => Http::response(jpeg(), 200),
        '*' => Http::response('unexpected', 500),
    ]);

    expect(coverForIsbn()->toString())->toBe('https://bathys.test/storage/'.coverPath());
});

it('refuses an ISBN cover redirect to a host that is not allowed, and logs why', function () {
    Log::spy();
    Http::fake([ISBN_COVER => Http::response('', 302, ['Location' => 'https://evil.example/x.jpg']), '*' => Http::response('unexpected', 500)]);

    expect(coverForIsbn())->toBeNull();
    expect(Storage::disk('public')->allFiles())->toBe([]);
    Http::assertNotSent(fn (Request $request) => str_contains($request->url(), 'evil.example'));
    Log::shouldHaveReceived('info')->withArgs(fn (string $message, array $context) => isset($context['reason']))->once();
});

it('returns null for an ISBN with no cover, not a JPEG, or too large', function (mixed $response) {
    Http::fake(['covers.openlibrary.org/*' => $response]);

    expect(coverForIsbn())->toBeNull();
    expect(Storage::disk('public')->allFiles())->toBe([]);
})->with([
    'no cover' => fn () => Http::response('', 404),
    'not a jpeg' => fn () => Http::response('<html></html>', 200),
    'too large' => fn () => Http::response(jpeg(2 * 1024 * 1024 + 10), 200),
]);

it('makes no ISBN cover request when no contact is configured, and logs a warning', function () {
    Log::spy();
    Http::fake();

    expect(coverForIsbn(contact: ''))->toBeNull();
    Http::assertNothingSent();
    Log::shouldHaveReceived('warning')->once();
});

it('returns null when the ISBN cover request fails', function () {
    Log::spy();
    Http::fake(['covers.openlibrary.org/*' => fn () => throw new ConnectionException('down')]);

    expect(coverForIsbn())->toBeNull();
    Log::shouldHaveReceived('warning')->once();
});

const CURRENT_COVER = 'https://bathys.test/storage/covers/current.jpg';

function discard(string $url, string $current = CURRENT_COVER): void
{
    coversAdapter()->discardCover(BookId::fromString(COVER_BOOK_ID), CoverUrl::fromString($url), CoverUrl::fromString($current));
}

it('deletes one of our own cover files', function (string $name) {
    Storage::disk('public')->put('covers/'.$name, 'x');
    Storage::disk('public')->put('covers/other.jpg', 'x');

    discard('https://bathys.test/storage/covers/'.$name);

    Storage::disk('public')->assertMissing('covers/'.$name);
    Storage::disk('public')->assertExists('covers/other.jpg');
})->with([
    'content-addressed' => COVER_BOOK_ID.'-0123456789ab.jpg',
    'the older plain name' => COVER_BOOK_ID.'.jpg',
]);

it('keeps the file when the old and new addresses differ only cosmetically', function (string $previous) {
    // Regression: comparing full URLs let a cosmetic difference delete the file just written.
    $path = 'covers/'.COVER_BOOK_ID.'-0123456789ab.jpg';
    Storage::disk('public')->put($path, 'x');

    discard($previous, 'https://bathys.test/storage/'.$path);

    Storage::disk('public')->assertExists($path);
})->with([
    'explicit port' => 'https://bathys.test:443/storage/covers/'.COVER_BOOK_ID.'-0123456789ab.jpg',
    'query string' => 'https://bathys.test/storage/covers/'.COVER_BOOK_ID.'-0123456789ab.jpg?v=1',
    'host casing' => 'https://BATHYS.test/storage/covers/'.COVER_BOOK_ID.'-0123456789ab.jpg',
]);

it('never deletes a committed public/covers file or another book\'s cover', function (string $url) {
    Storage::disk('public')->put('covers/getting-things-done.jpg', 'x');
    Storage::disk('public')->put('covers/0198d6a2-2222-7000-8000-000000000002.jpg', 'x');
    $committed = public_path('covers/getting-things-done.jpg');
    $before = is_file($committed);

    discard($url);

    Storage::disk('public')->assertExists('covers/getting-things-done.jpg');
    Storage::disk('public')->assertExists('covers/0198d6a2-2222-7000-8000-000000000002.jpg');
    expect(is_file($committed))->toBe($before);
})->with([
    'committed file' => 'https://bathys.test/covers/getting-things-done.jpg',
    'committed file under storage path' => 'https://bathys.test/storage/covers/getting-things-done.jpg',
    'another book' => 'https://bathys.test/storage/covers/0198d6a2-2222-7000-8000-000000000002.jpg',
    'another host' => 'https://example.com/storage/covers/'.COVER_BOOK_ID.'.jpg',
    'path trick' => 'https://bathys.test/storage/covers/'.COVER_BOOK_ID.'/../getting-things-done.jpg',
]);
