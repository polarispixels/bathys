<?php

declare(strict_types=1);

use App\Models\BookRecord;
use Bathys\Application\ListBooks;
use Bathys\Domain\Book\Author;
use Bathys\Domain\Book\Book;
use Bathys\Domain\Book\Status;
use Database\Seeders\ShelfSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Tests\TestCase;

uses(TestCase::class, RefreshDatabase::class);

// RefreshDatabase runs every migration, including the one that loads the shelf list.

/** @return list<Book> */
function shelfBooks(): array
{
    return app(ListBooks::class)->execute(Status::OnShelf);
}

/** @return list<string> */
function shelfTitles(): array
{
    return array_map(fn (Book $book): string => $book->title()->toString(), shelfBooks());
}

function runShelfListMigration(): void
{
    $migration = require database_path('migrations/2026_12_05_000010_load_the_shelf_list.php');
    $migration->up();
}

it('leaves 47 books on the shelf after the migrations (49 loaded, 2 removed later)', function () {
    expect(shelfBooks())->toHaveCount(47);
});

it('loads every book through the domain rules', function () {
    expect(shelfTitles())->toHaveCount(47);
});

it('has no title twice, ignoring case', function () {
    $lower = array_map('mb_strtolower', shelfTitles());

    expect(array_unique($lower))->toHaveCount(count($lower));
});

it('stores special titles and authors exactly', function () {
    $books = collect(shelfBooks());
    $authorsOf = fn (string $title): array => array_map(
        fn (Author $author): string => $author->toString(),
        $books->first(fn (Book $book): bool => $book->title()->toString() === $title)->authors(),
    );

    expect(shelfTitles())->toContain('The $100 Startup')
        ->and($authorsOf('How to Be a Great Boss'))->toBe(['Gino Wickman', 'René Boer'])
        ->and($authorsOf('Not In Vain, Volume I'))->toBe([]);
});

it('keeps the first eight and does not duplicate the six that overlap', function () {
    $titles = shelfTitles();
    $counts = array_count_values($titles);

    foreach (ShelfSeeder::BOOKS as $entry) {
        expect($counts[$entry['title']] ?? 0)->toBe(1);
    }

    $overlap = [
        'What Color Is Your Parachute?', 'Rich Dad Poor Dad', 'Good to Great',
        'The Checklist Manifesto', 'Secrets of Closing the Sale', 'Building a StoryBrand',
    ];
    foreach ($overlap as $title) {
        expect($counts[$title])->toBe(1);
    }
});

it('adds every book with no ISBN, no cover of its own (the cover migration adds some), depth 0, on the shelf, and one or two categories (the categories migration adds them)', function () {
    foreach (shelfBooks() as $book) {
        expect($book->isbn())->toBeNull()
            ->and($book->coverUrl()?->toString() ?? 'https://bathys.polarispixels.com/covers/')->toStartWith('https://bathys.polarispixels.com/covers/')
            ->and($book->depth()->value)->toBe(0)
            ->and(count($book->categoryIds()))->toBeBetween(1, 2)
            ->and($book->status())->toBe(Status::OnShelf);
    }
});

it('adds nothing the second time it runs', function () {
    // A later migration removed two of these books, so a rerun puts those two
    // back (it cannot know they were removed). Production never reruns a
    // migration. What matters is that a further run adds nothing.
    runShelfListMigration();
    expect(shelfBooks())->toHaveCount(49);

    runShelfListMigration();
    expect(shelfBooks())->toHaveCount(49);
});

it('skips a title that differs only in case or surrounding whitespace', function () {
    BookRecord::query()->delete();
    DB::table('books')->insert([
        'id' => (string) Str::uuid7(),
        'title' => ' the tipping point ',
        'authors' => '[]',
        'status' => 'shelf',
        'added_at' => now()->utc()->format('Y-m-d H:i:sP'),
        'created_at' => now(),
        'updated_at' => now(),
    ]);

    runShelfListMigration();

    $matches = DB::table('books')->whereRaw('lower(trim(title)) = ?', ['the tipping point'])->count();
    expect($matches)->toBe(1)
        ->and(DB::table('books')->count())->toBe(47);
});

it('leaves a book that was edited since untouched', function () {
    // Good to Great is in the list and already on the shelf. Give it the kind
    // of details Ryan will add later, then run the migration again.
    DB::table('books')->where('title', 'Good to Great')->update(['isbn' => '9780066620992', 'depth' => 3]);
    $before = (array) DB::table('books')->where('title', 'Good to Great')->first();

    runShelfListMigration();

    expect((array) DB::table('books')->where('title', 'Good to Great')->first())->toBe($before)
        ->and(DB::table('books')->where('title', 'Good to Great')->count())->toBe(1);
});
