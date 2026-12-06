<?php

declare(strict_types=1);

use App\Models\BookRecord;
use Bathys\Application\AddBook;
use Bathys\Application\AddCategory;
use Bathys\Application\BookAlreadyInCatalog;
use Bathys\Application\CategorizeBook;
use Bathys\Application\ListBooks;
use Bathys\Application\ListCategories;
use Bathys\Application\RemoveCategory;
use Bathys\Application\SetDepth;
use Bathys\Domain\Book\Depth;
use Bathys\Domain\Book\Isbn;
use Bathys\Domain\Book\Status;
use Bathys\Domain\Book\Title;
use Bathys\Domain\Category\CategoryName;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

uses(TestCase::class, RefreshDatabase::class);

// The first shelf is seeded by a migration, so every test starts with 49 books (the first eight, then the shelf list).

it('moves a wanted book to the shelf when it is added again, on the real database', function () {
    $add = app(AddBook::class);
    $add->execute(Title::fromString('Dune'), [], Status::Wanted, Isbn::fromString('9780306406157'));

    $add->execute(Title::fromString('Dune'), [], Status::OnShelf, Isbn::fromString('0-306-40615-2'));

    $rows = BookRecord::query()->where('isbn', '9780306406157')->get();
    expect($rows)->toHaveCount(1)
        ->and($rows->first()->status)->toBe('shelf');
});

it('refuses a repeat on the real database', function () {
    $add = app(AddBook::class);
    $add->execute(Title::fromString('Dune'), [], Status::OnShelf, Isbn::fromString('9780306406157'));

    expect(fn () => $add->execute(Title::fromString('Dune'), [], Status::OnShelf, Isbn::fromString('9780306406157')))
        ->toThrow(BookAlreadyInCatalog::class);
});

it('removes a category and keeps its books, on the real database', function () {
    // The first categories come from a migration; this test starts from none.
    DB::table('categories')->delete();
    $category = app(AddCategory::class)->execute(CategoryName::fromString('Strategy'));
    $one = app(AddBook::class)->execute(Title::fromString('One'))->book();
    $two = app(AddBook::class)->execute(Title::fromString('Two'))->book();
    app(CategorizeBook::class)->execute($one->id(), $category->id());
    app(CategorizeBook::class)->execute($two->id(), $category->id());

    app(RemoveCategory::class)->execute($category->id());

    expect(BookRecord::query()->whereKey([$one->id()->toString(), $two->id()->toString()])->count())->toBe(2)
        ->and(DB::table('book_category')->count())->toBe(0)
        ->and(app(ListCategories::class)->execute())->toBe([]);
});

it('keeps a depth set on a book, on the real database', function () {
    $book = app(AddBook::class)->execute(Title::fromString('Dune'))->book();

    app(SetDepth::class)->execute($book->id(), Depth::ReadSyntopically);

    $listed = collect(app(ListBooks::class)->execute(Status::OnShelf))
        ->first(fn ($b): bool => $b->id()->equals($book->id()));
    expect($listed->depth())->toBe(Depth::ReadSyntopically);
});

it('leaves the seeded books as they were, except for the covers, categories, and summaries the later migrations attach', function () {
    $shelf = app(ListBooks::class)->execute(Status::OnShelf);

    expect($shelf)->toHaveCount(49);
    foreach ($shelf as $book) {
        expect($book->isbn())->toBeNull()
            ->and($book->coverUrl()?->toString() ?? 'https://bathys.polarispixels.com/covers/')->toStartWith('https://bathys.polarispixels.com/covers/')
            ->and($book->depth())->toBe(Depth::NotYetRead)
            ->and(count($book->categoryIds()))->toBeBetween(1, 2);
    }
});
