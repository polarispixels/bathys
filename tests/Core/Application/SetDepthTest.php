<?php

declare(strict_types=1);

use Bathys\Application\AddBook;
use Bathys\Application\BookNotFound;
use Bathys\Application\SetDepth;
use Bathys\Domain\Book\BookId;
use Bathys\Domain\Book\Depth;
use Bathys\Domain\Book\Status;
use Bathys\Domain\Book\Title;
use Tests\Doubles\FixedClock;
use Tests\Doubles\InMemoryBookRepository;
use Tests\Doubles\RecordingEnrichmentRequests;
use Tests\Doubles\SequentialIdGenerator;

function setDepthAdd(InMemoryBookRepository $repo, Status $status): BookId
{
    $add = new AddBook($repo, new SequentialIdGenerator, new FixedClock(new DateTimeImmutable('2026-11-07T15:04:05+00:00')), new RecordingEnrichmentRequests);

    return $add->execute(Title::fromString('Dune'), [], $status)->book()->id();
}

it('sets any level at any time', function () {
    $repo = new InMemoryBookRepository;
    $id = setDepthAdd($repo, Status::OnShelf);
    $setDepth = new SetDepth($repo);

    $setDepth->execute($id, Depth::ReadAnalytically);
    expect($repo->find($id)->depth())->toBe(Depth::ReadAnalytically);

    $setDepth->execute($id, Depth::Skimmed);
    expect($repo->find($id)->depth())->toBe(Depth::Skimmed);
});

it('sets a depth on a wanted book', function () {
    $repo = new InMemoryBookRepository;
    $id = setDepthAdd($repo, Status::Wanted);

    (new SetDepth($repo))->execute($id, Depth::ReadSuperficially);

    expect($repo->find($id)->depth())->toBe(Depth::ReadSuperficially);
});

it('says so when there is no such book', function () {
    expect(fn () => (new SetDepth(new InMemoryBookRepository))->execute(BookId::fromString('00000000-0000-7000-8000-000000000099'), Depth::Skimmed))
        ->toThrow(BookNotFound::class);
});
