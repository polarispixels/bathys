<?php

declare(strict_types=1);

use Bathys\Application\AddBook;
use Bathys\Application\BookNotFound;
use Bathys\Application\UncategorizeBook;
use Bathys\Domain\Book\BookId;
use Bathys\Domain\Book\Title;
use Bathys\Domain\Category\CategoryId;
use Tests\Doubles\FixedClock;
use Tests\Doubles\InMemoryBookRepository;
use Tests\Doubles\RecordingEnrichmentRequests;
use Tests\Doubles\SequentialIdGenerator;

function uncategorizeBookAdd(InMemoryBookRepository $books): BookId
{
    $add = new AddBook($books, new SequentialIdGenerator, new FixedClock(new DateTimeImmutable('2026-11-07T15:04:05+00:00')), new RecordingEnrichmentRequests);

    return $add->execute(Title::fromString('Dune'))->book()->id();
}

it('takes a book out of a category', function () {
    $books = new InMemoryBookRepository;
    $bookId = uncategorizeBookAdd($books);
    $categoryId = CategoryId::fromString('00000000-0000-7000-9000-000000000001');
    $book = $books->find($bookId);
    $book->categorize($categoryId);
    $books->save($book);

    (new UncategorizeBook($books))->execute($bookId, $categoryId);

    expect($books->find($bookId)->isIn($categoryId))->toBeFalse();
});

it('does nothing when the book is not in it, even if the category is gone', function () {
    $books = new InMemoryBookRepository;
    $bookId = uncategorizeBookAdd($books);

    $book = (new UncategorizeBook($books))->execute($bookId, CategoryId::fromString('00000000-0000-7000-9000-000000000099'));

    expect($book->categoryIds())->toBe([])
        ->and($books->find($bookId)->categoryIds())->toBe([]);
});

it('says so when there is no such book', function () {
    expect(fn () => (new UncategorizeBook(new InMemoryBookRepository))->execute(BookId::fromString('00000000-0000-7000-8000-000000000099'), CategoryId::fromString('00000000-0000-7000-9000-000000000001')))
        ->toThrow(BookNotFound::class);
});
