<?php

declare(strict_types=1);

use Bathys\Application\AddBook;
use Bathys\Application\BookAlreadyInCatalog;
use Bathys\Application\BookNotFound;
use Bathys\Application\EditBook;
use Bathys\Domain\Book\Author;
use Bathys\Domain\Book\BookId;
use Bathys\Domain\Book\CoverUrl;
use Bathys\Domain\Book\Depth;
use Bathys\Domain\Book\Isbn;
use Bathys\Domain\Book\Status;
use Bathys\Domain\Book\Title;
use Bathys\Domain\Category\CategoryId;
use Tests\Doubles\FixedClock;
use Tests\Doubles\InMemoryBookRepository;
use Tests\Doubles\RecordingEnrichmentRequests;
use Tests\Doubles\SequentialIdGenerator;

function editBookAdd(AddBook $add, string $title, ?Isbn $isbn = null, Status $status = Status::OnShelf): BookId
{
    return $add->execute(Title::fromString($title), [Author::fromString('Old Author')], $status, $isbn, CoverUrl::fromString('https://example.com/old.jpg'))->book()->id();
}

function editBookAddUseCase(InMemoryBookRepository $repo): AddBook
{
    return new AddBook($repo, new SequentialIdGenerator, new FixedClock(new DateTimeImmutable('2026-11-07T15:04:05+00:00')), new RecordingEnrichmentRequests);
}

it('replaces the title, authors, ISBN, and cover', function () {
    $repo = new InMemoryBookRepository;
    $add = editBookAddUseCase($repo);
    $id = editBookAdd($add, 'Old');

    (new EditBook($repo))->execute(
        $id,
        Title::fromString('New'),
        [Author::fromString('A One'), Author::fromString('B Two')],
        Isbn::fromString('9780306406157'),
        CoverUrl::fromString('https://example.com/new.jpg'),
    );

    $stored = $repo->find($id);
    expect($stored->title()->toString())->toBe('New')
        ->and($stored->authors())->toHaveCount(2)
        ->and($stored->isbn()->toString())->toBe('9780306406157')
        ->and($stored->coverUrl()->toString())->toBe('https://example.com/new.jpg');
});

it('clears the ISBN and cover', function () {
    $repo = new InMemoryBookRepository;
    $add = editBookAddUseCase($repo);
    $id = editBookAdd($add, 'Old', Isbn::fromString('9780306406157'));

    (new EditBook($repo))->execute($id, Title::fromString('Old'), [], null, null);

    $stored = $repo->find($id);
    expect($stored->isbn())->toBeNull()
        ->and($stored->coverUrl())->toBeNull()
        ->and($stored->authors())->toBe([]);
});

it('leaves status, depth, categories, and the added time alone', function () {
    $repo = new InMemoryBookRepository;
    $add = editBookAddUseCase($repo);
    $id = editBookAdd($add, 'Old', null, Status::Wanted);
    $book = $repo->find($id);
    $book->setDepth(Depth::ReadAnalytically);
    $category = CategoryId::fromString('00000000-0000-7000-9000-000000000001');
    $book->categorize($category);
    $repo->save($book);

    (new EditBook($repo))->execute($id, Title::fromString('New'), [], null, null);

    $stored = $repo->find($id);
    expect($stored->isWanted())->toBeTrue()
        ->and($stored->depth())->toBe(Depth::ReadAnalytically)
        ->and($stored->isIn($category))->toBeTrue()
        ->and($stored->addedAt()->format(DATE_ATOM))->toBe('2026-11-07T15:04:05+00:00');
});

it('refuses an ISBN another book holds', function () {
    $repo = new InMemoryBookRepository;
    $add = editBookAddUseCase($repo);
    $other = editBookAdd($add, 'Other', Isbn::fromString('9780306406157'));
    $id = editBookAdd($add, 'Mine');

    try {
        (new EditBook($repo))->execute($id, Title::fromString('Changed'), [], Isbn::fromString('0-306-40615-2'), null);
        $this->fail('Expected BookAlreadyInCatalog.');
    } catch (BookAlreadyInCatalog $refused) {
        expect($refused->existing()->id()->equals($other))->toBeTrue();
    }

    $stored = $repo->find($id);
    expect($stored->title()->toString())->toBe('Mine')
        ->and($stored->isbn())->toBeNull()
        ->and($stored->authors())->toHaveCount(1);
});

it('accepts its own ISBN unchanged', function () {
    $repo = new InMemoryBookRepository;
    $add = editBookAddUseCase($repo);
    $id = editBookAdd($add, 'Old', Isbn::fromString('9780306406157'));

    (new EditBook($repo))->execute($id, Title::fromString('Renamed'), [], Isbn::fromString('9780306406157'), null);

    expect($repo->find($id)->title()->toString())->toBe('Renamed');
});

it('says so when there is no such book', function () {
    $repo = new InMemoryBookRepository;

    expect(fn () => (new EditBook($repo))->execute(BookId::fromString('00000000-0000-7000-8000-000000000099'), Title::fromString('X'), [], null, null))
        ->toThrow(BookNotFound::class);
});
