<?php

declare(strict_types=1);

use Bathys\Application\AddBook;
use Bathys\Application\AddCategory;
use Bathys\Application\CategoryNotFound;
use Bathys\Application\RemoveCategory;
use Bathys\Domain\Book\Title;
use Bathys\Domain\Category\CategoryId;
use Bathys\Domain\Category\CategoryName;
use Tests\Doubles\FixedClock;
use Tests\Doubles\InMemoryBookRepository;
use Tests\Doubles\InMemoryCategoryRepository;
use Tests\Doubles\RecordingEnrichmentRequests;
use Tests\Doubles\SequentialIdGenerator;

it('takes the category off its books and removes no book', function () {
    $books = new InMemoryBookRepository;
    $categories = new InMemoryCategoryRepository;
    $ids = new SequentialIdGenerator;
    $addBook = new AddBook($books, $ids, new FixedClock(new DateTimeImmutable('2026-11-07T15:04:05+00:00')), new RecordingEnrichmentRequests);
    $addCategory = new AddCategory($categories, $ids);
    $doomed = $addCategory->execute(CategoryName::fromString('Fiction'));
    $other = $addCategory->execute(CategoryName::fromString('History'));

    $a = $addBook->execute(Title::fromString('A'))->book();
    $b = $addBook->execute(Title::fromString('B'))->book();
    $c = $addBook->execute(Title::fromString('C'))->book();
    $a->categorize($doomed->id());
    $b->categorize($doomed->id());
    $b->categorize($other->id());
    $books->save($a);
    $books->save($b);

    (new RemoveCategory($categories, $books))->execute($doomed->id());

    expect($books->all())->toHaveCount(3)
        ->and($books->find($a->id())->isIn($doomed->id()))->toBeFalse()
        ->and($books->find($b->id())->isIn($doomed->id()))->toBeFalse()
        ->and($books->find($b->id())->isIn($other->id()))->toBeTrue()
        ->and($books->find($c->id())->categoryIds())->toBe([])
        ->and($categories->find($doomed->id()))->toBeNull()
        ->and($categories->find($other->id()))->not->toBeNull();
});

it('says so when there is no such category', function () {
    expect(fn () => (new RemoveCategory(new InMemoryCategoryRepository, new InMemoryBookRepository))->execute(CategoryId::fromString('00000000-0000-7000-9000-000000000099')))
        ->toThrow(CategoryNotFound::class);
});
