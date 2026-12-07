<?php

declare(strict_types=1);

use Bathys\Application\ListBooks;
use Bathys\Domain\Book\Author;
use Bathys\Domain\Book\Book;
use Bathys\Domain\Book\Status;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Tests\TestCase;

uses(TestCase::class, RefreshDatabase::class);

// RefreshDatabase runs every migration, including the two under test here.

const TRIM_REMOVED = [
    'Psychedelic Chemistry',
    'Genealogy of the David Jackson Skinner Family of Berrien County, Georgia',
];

function runRemoveTwoBooks(): void
{
    $migration = require database_path('migrations/2026_12_06_000040_remove_two_books_from_the_catalog.php');
    $migration->up();
}

function runLoadFirstWishlist(): void
{
    $migration = require database_path('migrations/2026_12_06_000050_load_the_first_wishlist.php');
    $migration->up();
}

/** @return list<Book> */
function wantedBooks(): array
{
    return app(ListBooks::class)->execute(Status::Wanted);
}

/** @return list<string> */
function authorsOfWanted(string $title): array
{
    $book = collect(wantedBooks())->first(fn (Book $book): bool => $book->title()->toString() === $title);

    return array_map(fn (Author $author): string => $author->toString(), $book->authors());
}

it('removes the two books, their category links, and the cover file', function () {
    foreach (TRIM_REMOVED as $title) {
        expect(DB::table('books')->where('title', $title)->exists())->toBeFalse();
    }

    expect(app(ListBooks::class)->execute(Status::OnShelf))->toHaveCount(47)
        ->and(DB::table('book_category')->whereNotIn('book_id', DB::table('books')->select('id'))->count())->toBe(0)
        ->and(file_exists(public_path('covers/psychedelic-chemistry.jpg')))->toBeFalse();
});

it('keeps the History & Family category for its other books', function () {
    $count = DB::table('book_category')
        ->join('categories', 'categories.id', '=', 'book_category.category_id')
        ->where('categories.name', 'History & Family')
        ->count();

    expect($count)->toBe(2);
});

it('removes the Science category, which only Psychedelic Chemistry was in', function () {
    expect(DB::table('categories')->where('name', 'Science')->exists())->toBeFalse()
        ->and(DB::table('categories')->count())->toBe(13);
});

it('keeps the Science category if a book has joined it since', function () {
    $science = (string) Str::uuid7();
    DB::table('categories')->insert(['id' => $science, 'name' => 'Science', 'created_at' => now(), 'updated_at' => now()]);
    DB::table('book_category')->insert([
        'book_id' => DB::table('books')->where('title', 'Good to Great')->value('id'),
        'category_id' => $science,
    ]);

    runRemoveTwoBooks();

    expect(DB::table('categories')->where('id', $science)->exists())->toBeTrue();
});

it('does nothing when the two books are already gone', function () {
    $before = DB::table('books')->count();

    runRemoveTwoBooks();

    expect(DB::table('books')->count())->toBe($before);
});

it('puts 18 books on the wishlist, through the domain rules', function () {
    $books = wantedBooks();

    expect($books)->toHaveCount(18);

    foreach ($books as $book) {
        expect($book->isbn())->toBeNull()
            ->and($book->coverUrl())->toBeNull()
            ->and($book->depth()->value)->toBe(0)
            ->and($book->categoryIds())->toBe([]);
    }
});

it('stores curly apostrophes and several authors exactly', function () {
    $titles = array_map(fn (Book $book): string => $book->title()->toString(), wantedBooks());

    expect($titles)->toContain('Man’s Search for Meaning')
        ->and(authorsOfWanted('First Things First'))->toBe(['Stephen R. Covey', 'A. Roger Merrill', 'Rebecca R. Merrill'])
        ->and(authorsOfWanted('Meditations'))->toBe(['Marcus Aurelius']);
});

it('skips the two titles already on the shelf', function () {
    foreach (['What Color Is Your Parachute?', 'Getting Things Done'] as $title) {
        expect(DB::table('books')->where('title', $title)->count())->toBe(1)
            ->and(DB::table('books')->where('title', $title)->value('status'))->toBe('shelf');
    }
});

it('adds nothing the second time it runs', function () {
    runLoadFirstWishlist();

    expect(wantedBooks())->toHaveCount(18);
});

it('skips a title that differs only in case or surrounding whitespace', function () {
    DB::table('books')->where('status', 'wanted')->delete();
    DB::table('books')->insert([
        'id' => (string) Str::uuid7(),
        'title' => ' deep work ',
        'authors' => '[]',
        'status' => 'shelf',
        'added_at' => now()->utc()->format('Y-m-d H:i:sP'),
        'created_at' => now(),
        'updated_at' => now(),
    ]);

    runLoadFirstWishlist();

    expect(DB::table('books')->whereRaw('lower(trim(title)) = ?', ['deep work'])->count())->toBe(1)
        ->and(wantedBooks())->toHaveCount(17);
});
