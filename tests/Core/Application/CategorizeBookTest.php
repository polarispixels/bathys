<?php

declare(strict_types=1);

use Bathys\Application\AddBook;
use Bathys\Application\AddCategory;
use Bathys\Application\BookNotFound;
use Bathys\Application\CategorizeBook;
use Bathys\Application\CategoryNotFound;
use Bathys\Domain\Book\BookId;
use Bathys\Domain\Book\Title;
use Bathys\Domain\Category\CategoryId;
use Bathys\Domain\Category\CategoryName;
use Tests\Doubles\FixedClock;
use Tests\Doubles\InMemoryBookRepository;
use Tests\Doubles\InMemoryCategoryRepository;
use Tests\Doubles\RecordingEnrichmentRequests;
use Tests\Doubles\SequentialIdGenerator;

function categorizeBookSetup(): array
{
    $books = new InMemoryBookRepository;
    $categories = new InMemoryCategoryRepository;
    $ids = new SequentialIdGenerator;
    $book = (new AddBook($books, $ids, new FixedClock(new DateTimeImmutable('2026-11-07T15:04:05+00:00')), new RecordingEnrichmentRequests))->execute(Title::fromString('Dune'))->book();
    $category = (new AddCategory($categories, $ids))->execute(CategoryName::fromString('Fiction'));

    return [$books, $categories, $book->id(), $category->id()];
}

it('puts a book in a category', function () {
    [$books, $categories, $bookId, $categoryId] = categorizeBookSetup();

    (new CategorizeBook($books, $categories))->execute($bookId, $categoryId);

    expect($books->find($bookId)->isIn($categoryId))->toBeTrue();
});

it('holds a category once however often it is added', function () {
    [$books, $categories, $bookId, $categoryId] = categorizeBookSetup();
    $categorize = new CategorizeBook($books, $categories);

    $categorize->execute($bookId, $categoryId);
    $categorize->execute($bookId, $categoryId);

    expect($books->find($bookId)->categoryIds())->toHaveCount(1);
});

it('refuses a category that does not exist and leaves the book as it was', function () {
    [$books, $categories, $bookId] = categorizeBookSetup();

    expect(fn () => (new CategorizeBook($books, $categories))->execute($bookId, CategoryId::fromString('00000000-0000-7000-9000-000000000099')))
        ->toThrow(CategoryNotFound::class)
        ->and($books->find($bookId)->categoryIds())->toBe([]);
});

it('says so when there is no such book', function () {
    [$books, $categories, , $categoryId] = categorizeBookSetup();

    expect(fn () => (new CategorizeBook($books, $categories))->execute(BookId::fromString('00000000-0000-7000-8000-000000000099'), $categoryId))
        ->toThrow(BookNotFound::class);
});
