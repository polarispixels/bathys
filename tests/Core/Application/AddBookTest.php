<?php

declare(strict_types=1);

use Bathys\Application\AddBook;
use Bathys\Application\BookAlreadyInCatalog;
use Bathys\Domain\Book\Author;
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

function addBookUseCase(InMemoryBookRepository $repo, ?RecordingEnrichmentRequests $enrichment = null): AddBook
{
    return new AddBook(
        $repo,
        new SequentialIdGenerator,
        new FixedClock(new DateTimeImmutable('2026-11-07T15:04:05+00:00')),
        $enrichment ?? new RecordingEnrichmentRequests,
    );
}

it('adds a book on the shelf with an id from the generator and the clock time', function () {
    $repo = new InMemoryBookRepository;
    $book = addBookUseCase($repo)->execute(Title::fromString('Good to Great'), [Author::fromString('Jim Collins')])->book();
    expect($book->id()->toString())->toBe('00000000-0000-7000-8000-000000000001')
        ->and($book->addedAt()->format(DATE_ATOM))->toBe('2026-11-07T15:04:05+00:00')
        ->and($book->isOnShelf())->toBeTrue()
        ->and($book->authors())->toHaveCount(1)
        ->and($repo->all())->toHaveCount(1);
});

it('adds a book with no authors', function () {
    $repo = new InMemoryBookRepository;
    $book = addBookUseCase($repo)->execute(Title::fromString('Dune'))->book();
    expect($book->authors())->toBe([])
        ->and($repo->all())->toHaveCount(1);
});

it('adds a wanted book with its authors, ISBN, and cover', function () {
    $repo = new InMemoryBookRepository;
    $added = addBookUseCase($repo)->execute(
        Title::fromString('Dune'),
        [Author::fromString('Frank Herbert')],
        Status::Wanted,
        Isbn::fromString('9780306406157'),
        CoverUrl::fromString('https://example.com/dune.jpg'),
    )->book();

    $stored = $repo->find($added->id());
    expect($stored->isWanted())->toBeTrue()
        ->and($stored->authors())->toHaveCount(1)
        ->and($stored->isbn()->toString())->toBe('9780306406157')
        ->and($stored->coverUrl()->toString())->toBe('https://example.com/dune.jpg');
});

it('starts every book unread and uncategorized', function () {
    $repo = new InMemoryBookRepository;
    $added = addBookUseCase($repo)->execute(Title::fromString('Dune'))->book();

    $stored = $repo->find($added->id());
    expect($stored->depth())->toBe(Depth::NotYetRead)
        ->and($stored->categoryIds())->toBe([]);
});

it('moves a wanted book to the shelf when it is added again for the shelf', function () {
    $repo = new InMemoryBookRepository;
    $add = addBookUseCase($repo);
    $wanted = $add->execute(Title::fromString('Original Title'), [], Status::Wanted, Isbn::fromString('9780306406157'))->book();
    $stored = $repo->find($wanted->id());
    $stored->setDepth(Depth::ReadSuperficially);
    $category = CategoryId::fromString('00000000-0000-7000-9000-000000000001');
    $stored->categorize($category);
    $repo->save($stored);

    $again = $add->execute(Title::fromString('Different Title'), [], Status::OnShelf, Isbn::fromString('0-306-40615-2'))->book();

    $kept = $repo->find($wanted->id());
    expect($again->id()->equals($wanted->id()))->toBeTrue()
        ->and($again->title()->toString())->toBe('Original Title')
        ->and($kept->title()->toString())->toBe('Original Title')
        ->and($kept->isOnShelf())->toBeTrue()
        ->and($kept->depth())->toBe(Depth::ReadSuperficially)
        ->and($kept->isIn($category))->toBeTrue()
        ->and($repo->all())->toHaveCount(1);
});

it('refuses a repeat of a book already on the shelf', function (Status $first, Status $second) {
    $repo = new InMemoryBookRepository;
    $add = addBookUseCase($repo);
    $isbn = Isbn::fromString('9780306406157');
    $stored = $add->execute(Title::fromString('Dune'), [], $first, $isbn)->book();

    try {
        $add->execute(Title::fromString('Dune again'), [], $second, $isbn);
        $this->fail('Expected BookAlreadyInCatalog.');
    } catch (BookAlreadyInCatalog $refused) {
        expect($refused->existing()->id()->equals($stored->id()))->toBeTrue();
    }

    expect($repo->all())->toHaveCount(1)
        ->and($repo->all()[0]->title()->toString())->toBe('Dune')
        ->and($repo->all()[0]->status())->toBe($first);
})->with([
    'shelf onto shelf' => [Status::OnShelf, Status::OnShelf],
    'wanted onto wanted' => [Status::Wanted, Status::Wanted],
    'shelf then wanted' => [Status::OnShelf, Status::Wanted],
]);

it('reports a new book as created, not moved from the wishlist', function () {
    $added = addBookUseCase(new InMemoryBookRepository)->execute(Title::fromString('Dune'));

    expect($added->wasMovedFromWishlist())->toBeFalse();
});

it('reports a wanted book bought for the shelf as moved from the wishlist', function () {
    $repo = new InMemoryBookRepository;
    $add = addBookUseCase($repo);
    $wanted = $add->execute(Title::fromString('Dune'), [], Status::Wanted, Isbn::fromString('9780306406157'));

    $bought = $add->execute(Title::fromString('Dune'), [], Status::OnShelf, Isbn::fromString('9780306406157'));

    expect($bought->wasMovedFromWishlist())->toBeTrue()
        ->and($bought->book()->id()->equals($wanted->book()->id()))->toBeTrue();
});

// Spec decision 30: the same title is a repeat when the authors overlap or one side has none.

it('refuses a repeat by title when the books share an author', function () {
    $repo = new InMemoryBookRepository;
    $add = addBookUseCase($repo);
    $add->execute(Title::fromString('Dune'), [Author::fromString('Frank Herbert'), Author::fromString('Other Person')]);

    try {
        $add->execute(Title::fromString('Dune'), [Author::fromString('Frank Herbert')]);
        $this->fail('Expected BookAlreadyInCatalog.');
    } catch (BookAlreadyInCatalog $refused) {
        expect($refused->getMessage())->toContain('Dune')
            ->and($refused->getMessage())->toContain('Frank Herbert')
            ->and($refused->getMessage())->toContain('shelf');
    }

    expect($repo->all())->toHaveCount(1);
});

it('refuses a repeat by title when either side has no authors', function (array $first, array $second) {
    $repo = new InMemoryBookRepository;
    $add = addBookUseCase($repo);
    $add->execute(Title::fromString('Dune'), $first);

    expect(fn () => $add->execute(Title::fromString('Dune'), $second))->toThrow(BookAlreadyInCatalog::class)
        ->and($repo->all())->toHaveCount(1);
})->with([
    'existing has none' => [[], [Author::fromString('Frank Herbert')]],
    'new has none' => [[Author::fromString('Frank Herbert')], []],
    'neither has any' => [[], []],
]);

it('matches a shared author ignoring case and spacing, as Claude may type a name differently', function () {
    $repo = new InMemoryBookRepository;
    $add = addBookUseCase($repo);
    $add->execute(Title::fromString('Cosmos'), [Author::fromString('Carl Sagan')]);

    expect(fn () => $add->execute(Title::fromString('Cosmos'), [Author::fromString('carl  SAGAN')]))->toThrow(BookAlreadyInCatalog::class)
        ->and($repo->all())->toHaveCount(1);
});

it('adds a book with the same title and different authors', function () {
    $repo = new InMemoryBookRepository;
    $add = addBookUseCase($repo);
    $add->execute(Title::fromString('Poems'), [Author::fromString('Mary Oliver')]);
    $add->execute(Title::fromString('Poems'), [Author::fromString('Billy Collins')]);

    expect($repo->all())->toHaveCount(2);
});

it('treats titles that differ only in case and spacing as the same', function () {
    $repo = new InMemoryBookRepository;
    $add = addBookUseCase($repo);
    $add->execute(Title::fromString('The Pragmatic Programmer'), [Author::fromString('Andy Hunt')]);

    expect(fn () => $add->execute(Title::fromString('  the   PRAGMATIC programmer '), [Author::fromString('Andy Hunt')]))
        ->toThrow(BookAlreadyInCatalog::class);
});

it('moves a wanted book to the shelf when added again by title for the shelf', function () {
    $repo = new InMemoryBookRepository;
    $add = addBookUseCase($repo);
    $wanted = $add->execute(Title::fromString('Dune'), [Author::fromString('Frank Herbert')], Status::Wanted)->book();

    $bought = $add->execute(Title::fromString('dune'), [Author::fromString('Frank Herbert')], Status::OnShelf);

    expect($bought->wasMovedFromWishlist())->toBeTrue()
        ->and($bought->book()->id()->equals($wanted->id()))->toBeTrue()
        ->and($repo->find($wanted->id())->isOnShelf())->toBeTrue()
        ->and($repo->all())->toHaveCount(1);
});

it('refuses a wanted add when the title is already wanted, and names its status', function () {
    $repo = new InMemoryBookRepository;
    $add = addBookUseCase($repo);
    $add->execute(Title::fromString('Dune'), [], Status::Wanted);

    try {
        $add->execute(Title::fromString('Dune'), [], Status::Wanted);
        $this->fail('Expected BookAlreadyInCatalog.');
    } catch (BookAlreadyInCatalog $refused) {
        expect($refused->getMessage())->toContain('wanted');
    }
});

it('refuses a wanted add when the title is already on the shelf', function () {
    $repo = new InMemoryBookRepository;
    $add = addBookUseCase($repo);
    $add->execute(Title::fromString('Dune'), [], Status::OnShelf);

    expect(fn () => $add->execute(Title::fromString('Dune'), [], Status::Wanted))->toThrow(BookAlreadyInCatalog::class)
        ->and($repo->all())->toHaveCount(1);
});

it('refuses rather than guess when the title matches a shelf book and a wanted one', function (bool $shelfFirst) {
    $repo = new InMemoryBookRepository;
    $add = addBookUseCase($repo);
    $first = $shelfFirst ? [Status::OnShelf, 'Mary Oliver'] : [Status::Wanted, 'Billy Collins'];
    $second = $shelfFirst ? [Status::Wanted, 'Billy Collins'] : [Status::OnShelf, 'Mary Oliver'];
    $add->execute(Title::fromString('Poems'), [Author::fromString($first[1])], $first[0]);
    $add->execute(Title::fromString('Poems'), [Author::fromString($second[1])], $second[0]);

    // No authors given, so both match. Moving one of them would be a guess.
    expect(fn () => $add->execute(Title::fromString('Poems'), [], Status::OnShelf))->toThrow(BookAlreadyInCatalog::class);

    $wanted = array_filter($repo->all(), fn ($book) => $book->isWanted());
    expect($wanted)->toHaveCount(1);
})->with(['shelf book stored first' => [true], 'wanted book stored first' => [false]]);

it('asks for enrichment of a newly added book', function () {
    $enrichment = new RecordingEnrichmentRequests;

    $book = addBookUseCase(new InMemoryBookRepository, $enrichment)->execute(Title::fromString('Dune'))->book();

    expect($enrichment->requested)->toBe([$book->id()->toString()]);
});

it('does not ask for enrichment when a wanted book moves to the shelf', function () {
    $repo = new InMemoryBookRepository;
    $enrichment = new RecordingEnrichmentRequests;
    $add = addBookUseCase($repo, $enrichment);
    $add->execute(Title::fromString('Dune'), [], Status::Wanted);
    $enrichment->requested = [];

    $add->execute(Title::fromString('Dune'));

    expect($enrichment->requested)->toBe([]);
});

it('does not ask for enrichment when the add is refused', function () {
    $repo = new InMemoryBookRepository;
    $enrichment = new RecordingEnrichmentRequests;
    $add = addBookUseCase($repo, $enrichment);
    $add->execute(Title::fromString('Dune'));
    $enrichment->requested = [];

    expect(fn () => $add->execute(Title::fromString('Dune')))->toThrow(BookAlreadyInCatalog::class)
        ->and($enrichment->requested)->toBe([]);
});
