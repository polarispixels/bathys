<?php

declare(strict_types=1);

use Bathys\Application\AddBook;
use Bathys\Application\BookNotFound;
use Bathys\Application\RemoveBook;
use Bathys\Domain\Book\BookId;
use Bathys\Domain\Book\Title;
use Tests\Doubles\FixedClock;
use Tests\Doubles\InMemoryBookRepository;
use Tests\Doubles\RecordingEnrichmentRequests;
use Tests\Doubles\SequentialIdGenerator;

it('removes the book', function () {
    $repo = new InMemoryBookRepository;
    $add = new AddBook($repo, new SequentialIdGenerator, new FixedClock(new DateTimeImmutable('2026-11-07T15:04:05+00:00')), new RecordingEnrichmentRequests);
    $gone = $add->execute(Title::fromString('Gone'))->book();
    $stays = $add->execute(Title::fromString('Stays'))->book();

    (new RemoveBook($repo))->execute($gone->id());

    expect($repo->find($gone->id()))->toBeNull()
        ->and($repo->all())->toHaveCount(1)
        ->and($repo->all()[0]->id()->equals($stays->id()))->toBeTrue();
});

it('says so when there is no such book', function () {
    expect(fn () => (new RemoveBook(new InMemoryBookRepository))->execute(BookId::fromString('00000000-0000-7000-8000-000000000099')))
        ->toThrow(BookNotFound::class);
});
