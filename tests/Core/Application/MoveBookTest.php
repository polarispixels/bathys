<?php

declare(strict_types=1);

use Bathys\Application\AddBook;
use Bathys\Application\BookNotFound;
use Bathys\Application\MoveBook;
use Bathys\Domain\Book\Author;
use Bathys\Domain\Book\BookId;
use Bathys\Domain\Book\Depth;
use Bathys\Domain\Book\Isbn;
use Bathys\Domain\Book\Status;
use Bathys\Domain\Book\Title;
use Bathys\Domain\Category\CategoryId;
use Tests\Doubles\FixedClock;
use Tests\Doubles\InMemoryBookRepository;
use Tests\Doubles\RecordingEnrichmentRequests;
use Tests\Doubles\SequentialIdGenerator;

function moveBookAdd(InMemoryBookRepository $repo, Status $status): BookId
{
    $add = new AddBook($repo, new SequentialIdGenerator, new FixedClock(new DateTimeImmutable('2026-11-07T15:04:05+00:00')), new RecordingEnrichmentRequests);

    return $add->execute(Title::fromString('Dune'), [Author::fromString('Frank Herbert')], $status, Isbn::fromString('9780306406157'))->book()->id();
}

it('moves a wanted book to the shelf and back, keeping everything else', function () {
    $repo = new InMemoryBookRepository;
    $id = moveBookAdd($repo, Status::Wanted);
    $book = $repo->find($id);
    $book->setDepth(Depth::Skimmed);
    $category = CategoryId::fromString('00000000-0000-7000-9000-000000000001');
    $book->categorize($category);
    $repo->save($book);
    $move = new MoveBook($repo);

    $move->execute($id, Status::OnShelf);
    expect($repo->find($id)->isOnShelf())->toBeTrue();

    $move->execute($id, Status::Wanted);
    $stored = $repo->find($id);
    expect($stored->isWanted())->toBeTrue()
        ->and($stored->title()->toString())->toBe('Dune')
        ->and($stored->authors())->toHaveCount(1)
        ->and($stored->isbn()->toString())->toBe('9780306406157')
        ->and($stored->depth())->toBe(Depth::Skimmed)
        ->and($stored->isIn($category))->toBeTrue()
        ->and($stored->addedAt()->format(DATE_ATOM))->toBe('2026-11-07T15:04:05+00:00');
});

it('does nothing when the book is already there', function () {
    $repo = new InMemoryBookRepository;
    $id = moveBookAdd($repo, Status::OnShelf);

    $moved = (new MoveBook($repo))->execute($id, Status::OnShelf);

    expect($moved->isOnShelf())->toBeTrue()
        ->and($repo->find($id)->isOnShelf())->toBeTrue()
        ->and($repo->all())->toHaveCount(1);
});

it('says so when there is no such book', function () {
    expect(fn () => (new MoveBook(new InMemoryBookRepository))->execute(BookId::fromString('00000000-0000-7000-8000-000000000099'), Status::Wanted))
        ->toThrow(BookNotFound::class);
});
