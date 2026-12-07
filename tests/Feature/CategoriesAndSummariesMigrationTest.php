<?php

declare(strict_types=1);

use Bathys\Application\ListBooks;
use Bathys\Domain\Book\Book;
use Bathys\Domain\Book\Status;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Tests\TestCase;

uses(TestCase::class, RefreshDatabase::class);

// RefreshDatabase runs every migration, including the one that loads the categories and summaries.

const CAT_SUM_NAMES = [
    'Career', 'Communication', 'Entrepreneurship', 'History & Family', 'Leadership & Management',
    'Literature & Poetry', 'Money & Investing', 'Music', 'Personal Development', 'Productivity',
    'Reading & Learning', 'Sales & Marketing', 'Science', 'Technology',
];

function catSumRun(): void
{
    $migration = require database_path('migrations/2026_12_06_000020_load_the_first_categories_and_summaries.php');
    $migration->up();
}

/** Puts the database back to what it was before this migration ran. */
function catSumReset(): void
{
    DB::table('categories')->delete();
    DB::table('books')->update(['summary' => null]);
}

/** @return list<string> */
function catSumCategoryNamesOf(string $title): array
{
    return DB::table('book_category')
        ->join('books', 'books.id', '=', 'book_category.book_id')
        ->join('categories', 'categories.id', '=', 'book_category.category_id')
        ->where('books.title', $title)
        ->orderBy('categories.name')
        ->pluck('categories.name')
        ->all();
}

/** @return array<string, array<string, mixed>> */
function catSumBookRowsWithout(string ...$columns): array
{
    return DB::table('books')->orderBy('id')->get()
        ->mapWithKeys(function (object $row) use ($columns): array {
            $values = (array) $row;
            foreach ($columns as $column) {
                unset($values[$column]);
            }

            return [$values['id'] => $values];
        })->all();
}

it('creates the 14 categories, and only those (Science was removed later with its one book)', function () {
    expect(DB::table('categories')->orderBy('name')->pluck('name')->all())->toBe(array_values(array_diff(CAT_SUM_NAMES, ['Science'])));
});

it('links the 47 shelf books to their categories, 54 links in all (56 before two books were removed)', function () {
    expect(DB::table('book_category')->count())->toBe(54)
        ->and(DB::table('books')->where('status', 'shelf')->count())->toBe(47);

    $perBook = DB::table('book_category')->selectRaw('book_id, count(*) as n')->groupBy('book_id')->pluck('n');

    expect($perBook)->toHaveCount(47)
        ->and($perBook->min())->toBe(1)
        ->and($perBook->max())->toBe(2)
        ->and($perBook->filter(fn (int $n): bool => $n === 2))->toHaveCount(7);
});

it('gives 41 books a summary (40 once Psychedelic Chemistry was removed) and leaves 7 shelf books with none', function () {
    expect(DB::table('books')->whereNotNull('summary')->count())->toBe(40)
        ->and(DB::table('books')->where('status', 'shelf')->whereNull('summary')->count())->toBe(7);
});

it('loads every book through the domain, so every summary passes Summary', function () {
    $books = app(ListBooks::class)->execute(Status::OnShelf);

    expect($books)->toHaveCount(47)
        ->and(count(array_filter($books, fn (Book $book): bool => $book->summary() !== null)))->toBe(40);
});

it('keeps a dollar sign in a title from being read as a variable', function () {
    expect(catSumCategoryNamesOf('The $100 Startup'))->toBe(['Entrepreneurship']);
});

it('changes nothing when run again', function () {
    $categories = DB::table('categories')->orderBy('id')->get()->all();
    $links = DB::table('book_category')->orderBy('book_id')->orderBy('category_id')->get()->all();
    $books = DB::table('books')->orderBy('id')->get()->all();

    catSumRun();

    expect(DB::table('categories')->orderBy('id')->get()->all())->toEqual($categories)
        ->and(DB::table('book_category')->orderBy('book_id')->orderBy('category_id')->get()->all())->toEqual($links)
        ->and(DB::table('books')->orderBy('id')->get()->all())->toEqual($books);
});

it('reuses a category that exists in another capitalization', function () {
    catSumReset();
    DB::table('categories')->insert(['id' => (string) Str::uuid7(), 'name' => ' technology ', 'created_at' => now(), 'updated_at' => now()]);

    catSumRun();

    expect(DB::table('categories')->count())->toBe(13)
        ->and(DB::table('categories')->whereRaw("lower(trim(name)) = 'technology'")->pluck('name')->all())->toBe([' technology '])
        ->and(DB::table('book_category')->count())->toBe(54);
});

it('keeps a summary and a category a book already had', function () {
    catSumReset();
    $bookId = DB::table('books')->where('title', 'Good to Great')->value('id');
    $mine = (string) Str::uuid7();
    DB::table('categories')->insert(['id' => $mine, 'name' => 'Mine', 'created_at' => now(), 'updated_at' => now()]);
    DB::table('book_category')->insert(['book_id' => $bookId, 'category_id' => $mine]);
    DB::table('books')->where('id', $bookId)->update(['summary' => 'My own words.']);

    catSumRun();

    expect(DB::table('books')->where('id', $bookId)->value('summary'))->toBe('My own words.')
        ->and(catSumCategoryNamesOf('Good to Great'))->toContain('Mine')
        ->and(DB::table('categories')->count())->toBe(14)
        ->and(DB::table('book_category')->count())->toBe(55);
});

it('changes no column of books but the summary and updated_at', function () {
    catSumReset();
    $before = catSumBookRowsWithout('summary', 'updated_at');

    catSumRun();

    expect(catSumBookRowsWithout('summary', 'updated_at'))->toEqual($before)
        ->and(DB::table('books')->whereNotNull('summary')->count())->toBe(40);
});
