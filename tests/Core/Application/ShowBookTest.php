<?php

declare(strict_types=1);

use Bathys\Application\AddBook;
use Bathys\Application\BookNotFound;
use Bathys\Application\ShowBook;
use Bathys\Domain\Book\BookId;
use Bathys\Domain\Book\Title;
use Tests\Doubles\FixedClock;
use Tests\Doubles\InMemoryBookRepository;
use Tests\Doubles\RecordingEnrichmentRequests;
use Tests\Doubles\SequentialIdGenerator;

it('finds a book by its id', function () {
    $repo = new InMemoryBookRepository;
    $added = (new AddBook($repo, new SequentialIdGenerator, new FixedClock(new DateTimeImmutable('2026-11-07T15:04:05+00:00')), new RecordingEnrichmentRequests))
        ->execute(Title::fromString('Dune'))->book();

    $found = (new ShowBook($repo))->execute($added->id());

    expect($found->id()->equals($added->id()))->toBeTrue()
        ->and($found->title()->toString())->toBe('Dune');
});

it('says so when there is no such book', function () {
    expect(fn () => (new ShowBook(new InMemoryBookRepository))->execute(BookId::fromString('00000000-0000-7000-8000-000000000099')))
        ->toThrow(BookNotFound::class);
});
