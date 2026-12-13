<?php

declare(strict_types=1);

use Bathys\Application\AddBook;
use Bathys\Application\AddCategory;
use Bathys\Application\BookAlreadyInCatalog;
use Bathys\Application\BookChanges;
use Bathys\Application\BookNotFound;
use Bathys\Application\CategoryNotFound;
use Bathys\Application\ChangeBook;
use Bathys\Domain\Book\Author;
use Bathys\Domain\Book\BookId;
use Bathys\Domain\Book\CoverUrl;
use Bathys\Domain\Book\Depth;
use Bathys\Domain\Book\InspectionalNotes;
use Bathys\Domain\Book\Isbn;
use Bathys\Domain\Book\ReadingNotes;
use Bathys\Domain\Book\Status;
use Bathys\Domain\Book\Summary;
use Bathys\Domain\Book\Title;
use Bathys\Domain\Category\CategoryId;
use Bathys\Domain\Category\CategoryName;
use Tests\Doubles\FixedClock;
use Tests\Doubles\InMemoryBookRepository;
use Tests\Doubles\InMemoryCategoryRepository;
use Tests\Doubles\RecordingEnrichmentRequests;
use Tests\Doubles\SequentialIdGenerator;

/** @return array{InMemoryBookRepository, InMemoryCategoryRepository, AddBook, AddCategory, ChangeBook} */
function changeBookWorld(): array
{
    $books = new InMemoryBookRepository;
    $categories = new InMemoryCategoryRepository;
    $ids = new SequentialIdGenerator;

    return [
        $books,
        $categories,
        new AddBook($books, $ids, new FixedClock(new DateTimeImmutable('2026-11-07T15:04:05+00:00')), new RecordingEnrichmentRequests),
        new AddCategory($categories, $ids),
        new ChangeBook($books, $categories),
    ];
}

function changeBookOriginal(AddBook $add, ?Isbn $isbn = null, string $title = 'Old'): BookId
{
    return $add->execute(
        Title::fromString($title),
        [Author::fromString('Old Author')],
        Status::OnShelf,
        $isbn,
        CoverUrl::fromString('https://example.com/old.jpg'),
    )->book()->id();
}

it('changes only the title and leaves the rest', function () {
    [$books, , $add, , $change] = changeBookWorld();
    $id = changeBookOriginal($add, Isbn::fromString('9780306406157'));

    $changed = $change->execute($id, BookChanges::none()->withTitle(Title::fromString('New')));

    $stored = $books->find($id);
    expect($changed->title()->toString())->toBe('New')
        ->and($stored->title()->toString())->toBe('New')
        ->and($stored->authors())->toHaveCount(1)
        ->and($stored->isbn()->toString())->toBe('9780306406157')
        ->and($stored->coverUrl()->toString())->toBe('https://example.com/old.jpg')
        ->and($stored->isOnShelf())->toBeTrue()
        ->and($stored->depth())->toBe(Depth::NotYetRead);
});

it('changes every part at once', function () {
    [$books, , $add, $addCategory, $change] = changeBookWorld();
    $id = changeBookOriginal($add);
    $fiction = $addCategory->execute(CategoryName::fromString('Fiction'));

    $change->execute($id, BookChanges::none()
        ->withTitle(Title::fromString('New'))
        ->withAuthors([Author::fromString('A One'), Author::fromString('B Two')])
        ->withIsbn(Isbn::fromString('9780306406157'))
        ->withCoverUrl(CoverUrl::fromString('https://example.com/new.jpg'))
        ->withStatus(Status::Wanted)
        ->withDepth(Depth::ReadAnalytically)
        ->withCategories([$fiction->id()]));

    $stored = $books->find($id);
    expect($stored->title()->toString())->toBe('New')
        ->and($stored->authors())->toHaveCount(2)
        ->and($stored->isbn()->toString())->toBe('9780306406157')
        ->and($stored->coverUrl()->toString())->toBe('https://example.com/new.jpg')
        ->and($stored->isWanted())->toBeTrue()
        ->and($stored->depth())->toBe(Depth::ReadAnalytically)
        ->and($stored->isIn($fiction->id()))->toBeTrue();
});

it('clears the ISBN when it is sent as null and keeps it when it is not sent', function () {
    [$books, , $add, , $change] = changeBookWorld();
    $id = changeBookOriginal($add, Isbn::fromString('9780306406157'));

    $change->execute($id, BookChanges::none()->withTitle(Title::fromString('Kept')));
    expect($books->find($id)->isbn()->toString())->toBe('9780306406157');

    $change->execute($id, BookChanges::none()->withIsbn(null));
    expect($books->find($id)->isbn())->toBeNull();
});

it('clears the cover when it is sent as null and keeps it when it is not sent', function () {
    [$books, , $add, , $change] = changeBookWorld();
    $id = changeBookOriginal($add);

    $change->execute($id, BookChanges::none()->withTitle(Title::fromString('Kept')));
    expect($books->find($id)->coverUrl()->toString())->toBe('https://example.com/old.jpg');

    $change->execute($id, BookChanges::none()->withCoverUrl(null));
    expect($books->find($id)->coverUrl())->toBeNull();
});

it('empties the categories when sent an empty list and keeps them when not sent', function () {
    [$books, , $add, $addCategory, $change] = changeBookWorld();
    $id = changeBookOriginal($add);
    $fiction = $addCategory->execute(CategoryName::fromString('Fiction'));
    $change->execute($id, BookChanges::none()->withCategories([$fiction->id()]));

    $change->execute($id, BookChanges::none()->withTitle(Title::fromString('Kept')));
    expect($books->find($id)->categoryIds())->toHaveCount(1);

    $change->execute($id, BookChanges::none()->withCategories([]));
    expect($books->find($id)->categoryIds())->toBe([]);
});

it('replaces the whole category list, counting a repeat once', function () {
    [$books, , $add, $addCategory, $change] = changeBookWorld();
    $id = changeBookOriginal($add);
    $fiction = $addCategory->execute(CategoryName::fromString('Fiction'));
    $history = $addCategory->execute(CategoryName::fromString('History'));
    $change->execute($id, BookChanges::none()->withCategories([$fiction->id()]));

    $change->execute($id, BookChanges::none()->withCategories([$history->id(), $history->id()]));

    $stored = $books->find($id);
    expect($stored->categoryIds())->toHaveCount(1)
        ->and($stored->isIn($history->id()))->toBeTrue()
        ->and($stored->isIn($fiction->id()))->toBeFalse();
});

it('accepts the ISBN the book already holds', function () {
    [$books, , $add, , $change] = changeBookWorld();
    $id = changeBookOriginal($add, Isbn::fromString('9780306406157'));

    $change->execute($id, BookChanges::none()->withIsbn(Isbn::fromString('0-306-40615-2'))->withTitle(Title::fromString('Renamed')));

    expect($books->find($id)->title()->toString())->toBe('Renamed');
});

it('refuses an ISBN another book holds and saves nothing', function () {
    [$books, , $add, , $change] = changeBookWorld();
    $other = changeBookOriginal($add, Isbn::fromString('9780306406157'), 'Other');
    $id = changeBookOriginal($add);

    try {
        $change->execute($id, BookChanges::none()->withTitle(Title::fromString('Changed'))->withIsbn(Isbn::fromString('9780306406157')));
        $this->fail('Expected BookAlreadyInCatalog.');
    } catch (BookAlreadyInCatalog $refused) {
        expect($refused->existing()->id()->equals($other))->toBeTrue();
    }

    expect($books->find($id)->title()->toString())->toBe('Old')
        ->and($books->find($id)->isbn())->toBeNull();
});

it('refuses an unknown category, names it, and saves nothing', function () {
    [$books, , $add, $addCategory, $change] = changeBookWorld();
    $id = changeBookOriginal($add);
    $real = $addCategory->execute(CategoryName::fromString('Fiction'));
    $missing = CategoryId::fromString('00000000-0000-7000-9000-000000000099');

    try {
        $change->execute($id, BookChanges::none()->withTitle(Title::fromString('Changed'))->withCategories([$real->id(), $missing]));
        $this->fail('Expected CategoryNotFound.');
    } catch (CategoryNotFound $refused) {
        expect($refused->categoryId()->equals($missing))->toBeTrue();
    }

    $stored = $books->find($id);
    expect($stored->title()->toString())->toBe('Old')
        ->and($stored->categoryIds())->toBe([]);
});

it('says so when there is no such book', function () {
    [, , , , $change] = changeBookWorld();

    expect(fn () => $change->execute(BookId::fromString('00000000-0000-7000-8000-000000000099'), BookChanges::none()))
        ->toThrow(BookNotFound::class);
});

it('returns the book unchanged for empty changes', function () {
    [$books, , $add, , $change] = changeBookWorld();
    $id = changeBookOriginal($add, Isbn::fromString('9780306406157'));

    $returned = $change->execute($id, BookChanges::none());

    expect($returned->title()->toString())->toBe('Old')
        ->and($books->find($id)->isbn()->toString())->toBe('9780306406157');
});

it('moves a book to the wishlist and back through the status', function () {
    [$books, , $add, , $change] = changeBookWorld();
    $id = changeBookOriginal($add);

    $change->execute($id, BookChanges::none()->withStatus(Status::Wanted));
    expect($books->find($id)->isWanted())->toBeTrue();

    $change->execute($id, BookChanges::none()->withStatus(Status::OnShelf));
    expect($books->find($id)->isOnShelf())->toBeTrue();
});

it('sets, keeps, and clears the summary', function () {
    [$books, , $add, , $change] = changeBookWorld();
    $id = changeBookOriginal($add);

    $change->execute($id, BookChanges::none()->withSummary(Summary::fromString('A book about habits.')));
    expect($books->find($id)->summary()->toString())->toBe('A book about habits.');

    $change->execute($id, BookChanges::none()->withTitle(Title::fromString('Kept')));
    expect($books->find($id)->summary()->toString())->toBe('A book about habits.');

    $change->execute($id, BookChanges::none()->withSummary(null));
    expect($books->find($id)->summary())->toBeNull();
});

it('sets, keeps, and clears the reading notes', function () {
    [$books, , $add, , $change] = changeBookWorld();
    $id = changeBookOriginal($add);

    $change->execute($id, BookChanges::none()->withReadingNotes(ReadingNotes::fromString("## Unity\n\nHabits compound.")));
    expect($books->find($id)->readingNotes()->toString())->toBe("## Unity\n\nHabits compound.");

    $change->execute($id, BookChanges::none()->withSummary(Summary::fromString('Kept.')));
    expect($books->find($id)->readingNotes()->toString())->toBe("## Unity\n\nHabits compound.");

    $change->execute($id, BookChanges::none()->withReadingNotes(null));
    expect($books->find($id)->readingNotes())->toBeNull();
});

it('sets, keeps, and clears the inspectional notes', function () {
    [$books, , $add, , $change] = changeBookWorld();
    $id = changeBookOriginal($add);

    $change->execute($id, BookChanges::none()->withInspectionalNotes(InspectionalNotes::fromString('### The one thing')));
    expect($books->find($id)->inspectionalNotes()->toString())->toBe('### The one thing');

    $change->execute($id, BookChanges::none()->withSummary(Summary::fromString('Kept.')));
    expect($books->find($id)->inspectionalNotes()->toString())->toBe('### The one thing');

    $change->execute($id, BookChanges::none()->withInspectionalNotes(null));
    expect($books->find($id)->inspectionalNotes())->toBeNull();
});
