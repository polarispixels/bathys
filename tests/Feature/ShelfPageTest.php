<?php

declare(strict_types=1);

use App\Models\BookRecord;
use Bathys\Application\AddBook;
use Bathys\Domain\Book\Status;
use Bathys\Domain\Book\Title;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Inertia\Testing\AssertableInertia as Assert;
use Tests\Support\Contract;
use Tests\TestCase;

uses(TestCase::class, RefreshDatabase::class);

it('lists the seeded shelf in title order', function () {
    // Seeded by the migrations (47 books on the shelf). Sorted: 0 Addicted to Busy, 1 Building a StoryBrand, 8 How to Read a Book ... 46 When Ohio Was Blue
    $this->get('/')->assertOk()->assertInertia(fn (Assert $page) => $page->component('shelf')
        ->has('books.data', 47)
        ->where('books.data.0.attributes.title', 'Addicted to Busy')
        ->where('books.data.1.attributes.title', 'Building a StoryBrand')
        ->where('books.data.46.attributes.title', 'When Ohio Was Blue')
        ->where('books.data.8.attributes.authors', ['Mortimer J. Adler', 'Charles Van Doren'])
        ->where('books.data.0.type', 'books')
        // The page builds each book's link from this id.
        ->where('books.data.0.id', fn (string $id): bool => Str::isUuid($id))
        ->where('books.data.0.attributes.status', 'shelf'));
});

it('passes the 13 categories in name order, in the contract shape, and every book in one or two of them', function () {
    $this->get('/')->assertOk()->assertInertia(function (Assert $page) {
        $page->has('categories.data', 13)
            ->where('categories.data.0.attributes.name', 'Career')
            ->where('categories.data.12.attributes.name', 'Technology');

        $props = $page->toArray()['props'];
        Contract::assertMatchesSchema($props['categories'], 'CategoryCollection');

        $known = array_column($props['categories']['data'], 'id');
        foreach ($props['books']['data'] as $book) {
            $linked = array_column($book['relationships']['categories']['data'], 'id');
            expect(count($linked))->toBeBetween(1, 2)
                ->and(array_diff($linked, $known))->toBe([]);
        }
    });
});

it('passes all six depth levels in order, in the contract shape', function () {
    $this->get('/')->assertOk()->assertInertia(function (Assert $page) {
        $page->has('depthLevels.data', 6);

        $levels = $page->toArray()['props']['depthLevels'];
        expect(array_column(array_column($levels['data'], 'attributes'), 'value'))->toBe([0, 1, 2, 3, 4, 5]);
        Contract::assertMatchesSchema($levels, 'DepthLevelCollection');
    });
});

it('shows the whole shelf when the category in the address is not one it knows', function (string $query) {
    // The browser does the filtering and ignores a value it cannot match.
    // The server must never trip over the parameter either.
    $this->get('/?'.$query)->assertOk()->assertInertia(fn (Assert $page) => $page->component('shelf')
        ->has('books.data', 47)
        ->has('categories.data', 13));
})->with([
    'not a uuid' => 'category=not-a-uuid',
    'a list' => 'category[]=x',
    'empty' => 'category=',
]);

it('passes an empty collection when there are no books', function () {
    BookRecord::query()->delete();

    $this->get('/')->assertOk()->assertInertia(fn (Assert $page) => $page->has('books.data', 0));
});

it('passes a book with no authors as an empty list', function () {
    BookRecord::query()->delete();
    app(AddBook::class)->execute(Title::fromString('Walden'));

    $this->get('/')->assertInertia(fn (Assert $page) => $page->where('books.data.0.attributes.authors', []));
});

it('gives each book every member the contract requires', function () {
    BookRecord::query()->delete();
    app(AddBook::class)->execute(Title::fromString('Walden'));

    $this->get('/')->assertInertia(fn (Assert $page) => $page->where('books.data.0.attributes.title', 'Walden')
        ->where('books.data.0.attributes.isbn', null)
        ->where('books.data.0.attributes.coverUrl', null)
        ->where('books.data.0.attributes.depth', 0)
        ->where('books.data.0.relationships.categories.data', []));
});

it('leaves wanted books off the shelf page', function () {
    BookRecord::query()->delete();
    app(AddBook::class)->execute(Title::fromString('Walden'));
    app(AddBook::class)->execute(Title::fromString('Emma'), [], Status::Wanted);

    $this->get('/')->assertInertia(fn (Assert $page) => $page->has('books.data', 1)
        ->where('books.data.0.attributes.title', 'Walden'));
});

it('always passes the wishlist beside the shelf, in title order, in the contract shape', function () {
    BookRecord::query()->delete();
    app(AddBook::class)->execute(Title::fromString('Walden'));
    app(AddBook::class)->execute(Title::fromString('Emma'), [], Status::Wanted);
    app(AddBook::class)->execute(Title::fromString('Dune'), [], Status::Wanted);

    $this->get('/')->assertOk()->assertInertia(function (Assert $page) {
        $page->component('shelf')
            ->has('books.data', 1)
            ->has('wanted.data', 2)
            ->where('wanted.data.0.attributes.title', 'Dune')
            ->where('wanted.data.1.attributes.status', 'wanted');

        Contract::assertMatchesSchema($page->toArray()['props']['wanted'], 'BookCollection');
    });
});

it('keeps the version meta tag', function () {
    $this->get('/')->assertSee('<meta name="app-version"', false);
});

it('gives the page the package.json version to display', function () {
    $version = json_decode((string) file_get_contents(base_path('package.json')), true)['version'];

    $this->get('/')
        ->assertInertia(fn (Assert $page) => $page->where('appVersion', $version));
});

it('rate limits the home page', function () {
    $this->get('/')->assertHeader('X-RateLimit-Limit', '60');
});

it('serves addedAt in UTC', function () {
    $this->get('/')->assertInertia(fn (Assert $page) => $page->where('books.data.0.attributes.addedAt', fn ($value) => str_ends_with((string) $value, '+00:00')));
});

it('stays light when the appearance cookie asks for dark', function () {
    // Light only until a dark palette is chosen (visual style design, decision 5).
    $html = $this->withUnencryptedCookie('appearance', 'dark')->get('/')->assertOk()->getContent();

    preg_match('/<html[^>]*>/', $html, $htmlTag);

    expect($htmlTag[0])->not->toMatch('/\\bdark\\b/')
        ->and($html)->not->toContain('prefers-color-scheme');
});

it('leaves every book\'s notes out of the shelf and wishlist props', function () {
    $shelf = app(AddBook::class)->execute(Title::fromString('Walden'))->book();
    $wanted = app(AddBook::class)->execute(Title::fromString('Emma'), [], Status::Wanted)->book();
    DB::table('books')->whereIn('id', [$shelf->id()->toString(), $wanted->id()->toString()])
        ->update(['reading_notes' => 'Studied.', 'inspectional_notes' => 'Inspected.']);

    $this->get('/')->assertOk()->assertInertia(function (Assert $page) {
        $props = $page->toArray()['props'];

        foreach ([...$props['books']['data'], ...$props['wanted']['data']] as $book) {
            expect($book['attributes'])->not->toHaveKeys(['readingNotes', 'inspectionalNotes']);
        }
        expect($props['wanted']['data'])->not->toBeEmpty();
    });
});
