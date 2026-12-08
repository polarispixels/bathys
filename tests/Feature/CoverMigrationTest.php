<?php

declare(strict_types=1);

use Bathys\Application\ListBooks;
use Bathys\Domain\Book\Book;
use Bathys\Domain\Book\Status;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

uses(TestCase::class, RefreshDatabase::class);

// RefreshDatabase runs every migration, including the one that attaches covers.

const COVER_BASE = 'https://bathys.polarispixels.com/covers/';

function runCoverMigration(): void
{
    $migration = require database_path('migrations/2026_12_06_000000_attach_the_first_covers.php');
    $migration->up();
}

/** @return list<string> */
function coverUrls(): array
{
    return DB::table('books')->whereNotNull('cover_url')->pluck('cover_url')->all();
}

/** @return array<string, array<string, mixed>> */
function bookRowsWithoutCovers(): array
{
    return DB::table('books')->orderBy('id')->get()
        ->mapWithKeys(function (object $row): array {
            $columns = (array) $row;
            unset($columns['cover_url'], $columns['updated_at']);

            return [$columns['id'] => $columns];
        })->all();
}

it('gives 32 books a cover (31 after Psychedelic Chemistry was removed), and the other 16 shelf books none', function () {
    expect(DB::table('books')->whereNotNull('cover_url')->count())->toBe(31)
        ->and(DB::table('books')->where('status', 'shelf')->whereNull('cover_url')->count())->toBe(16);
});

it('points every cover at a file that ships in public/covers', function () {
    foreach (coverUrls() as $url) {
        expect($url)->toStartWith(COVER_BASE)->and($url)->toEndWith('.jpg');
        expect(public_path('covers/'.substr($url, strlen(COVER_BASE))))->toBeFile();
    }
});

it('uses every image file for exactly one book', function () {
    $used = array_map(fn (string $url): string => substr($url, strlen(COVER_BASE)), coverUrls());
    $files = array_map('basename', glob(public_path('covers/*.jpg')));

    expect(array_unique($used))->toHaveCount(count($used))
        ->and(collect($used)->sort()->values()->all())->toBe(collect($files)->sort()->values()->all());
});

it('loads every book through the domain, so every address passes CoverUrl', function () {
    $books = app(ListBooks::class)->execute(Status::OnShelf);

    expect($books)->toHaveCount(47)
        ->and(count(array_filter($books, fn (Book $book): bool => $book->coverUrl() !== null)))->toBe(31);
});

it('keeps a dollar sign in a title from being read as a variable', function () {
    $cover = DB::table('books')->where('title', 'The $100 Startup')->value('cover_url');

    expect($cover)->toBe(COVER_BASE.'the-100-startup.jpg');
});

it('gives The Roofing Technology Blueprint Ryan\'s own cover', function () {
    $cover = DB::table('books')->where('title', 'The Roofing Technology Blueprint')->value('cover_url');

    expect($cover)->toBe(COVER_BASE.'the-roofing-technology-blueprint.jpg');
});

it('keeps a Roofing Technology Blueprint cover that was set by hand', function () {
    DB::table('books')->where('title', 'The Roofing Technology Blueprint')->update(['cover_url' => 'https://example.com/mine.jpg']);

    (require database_path('migrations/2026_12_08_000000_attach_the_roofing_technology_blueprint_cover.php'))->up();

    expect(DB::table('books')->where('title', 'The Roofing Technology Blueprint')->value('cover_url'))->toBe('https://example.com/mine.jpg');
});

it('changes nothing when run again', function () {
    $before = DB::table('books')->orderBy('id')->get()->all();

    runCoverMigration();

    expect(DB::table('books')->orderBy('id')->get()->all())->toEqual($before);
});

it('keeps a cover that was set by hand', function () {
    DB::table('books')->where('title', 'Good to Great')->update(['cover_url' => 'https://example.com/mine.jpg']);

    runCoverMigration();

    expect(DB::table('books')->where('title', 'Good to Great')->value('cover_url'))->toBe('https://example.com/mine.jpg');
});

it('changes no column but the cover and its updated_at', function () {
    DB::table('books')->update(['cover_url' => null]);
    $before = bookRowsWithoutCovers();

    runCoverMigration();

    expect(bookRowsWithoutCovers())->toEqual($before)
        ->and(DB::table('books')->whereNotNull('cover_url')->count())->toBe(30);
});
