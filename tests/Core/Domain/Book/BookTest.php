<?php

declare(strict_types=1);

use Bathys\Domain\Book\Author;
use Bathys\Domain\Book\Book;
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

function exampleBookId(string $last = '000000000001'): BookId
{
    return BookId::fromString('0192b4d8-7a3c-7e1f-9b2a-'.$last);
}

function authorNames(Book $book): array
{
    return array_map(fn (Author $a) => $a->toString(), $book->authors());
}

it('starts on the shelf with no authors when added with only a title', function () {
    $book = Book::add(exampleBookId(), Title::fromString('Dune'), new DateTimeImmutable('2026-11-07T10:00:00Z'));

    expect($book->isOnShelf())->toBeTrue()
        ->and($book->isWanted())->toBeFalse()
        ->and($book->authors())->toBe([]);
});

it('can be added as wanted', function () {
    $book = Book::add(exampleBookId(), Title::fromString('Dune'), new DateTimeImmutable('2026-11-07T10:00:00Z'), Status::Wanted);

    expect($book->status())->toBe(Status::Wanted)
        ->and($book->isWanted())->toBeTrue()
        ->and($book->isOnShelf())->toBeFalse();
});

it('keeps authors in cover order and drops a repeat', function () {
    $book = Book::add(exampleBookId(), Title::fromString('Dune'), new DateTimeImmutable('2026-11-07T10:00:00Z'));
    $a = Author::fromString('Mortimer J. Adler');
    $b = Author::fromString('Charles Van Doren');

    $book->creditAuthors($a, $b, $a);

    expect(authorNames($book))->toBe(['Mortimer J. Adler', 'Charles Van Doren']);
});

it('drops repeated authors given to the constructor too', function () {
    // Two separate objects with the same value, so the test proves de-duplication
    // compares by value, not by identity.
    $book = new Book(
        exampleBookId(),
        Title::fromString('Traction'),
        [Author::fromString('Gino Wickman'), Author::fromString('Gino Wickman')],
        Status::OnShelf,
        new DateTimeImmutable('2026-11-07T10:00:00Z'),
    );

    expect(authorNames($book))->toBe(['Gino Wickman']);
});

it('stores the moment it was added in UTC', function () {
    $book = Book::add(exampleBookId(), Title::fromString('Dune'), new DateTimeImmutable('2026-11-07T10:00:00-05:00'));

    expect($book->addedAt()->format('c'))->toBe('2026-11-07T15:00:00+00:00')
        ->and($book->addedAt()->getTimezone()->getName())->toBe('UTC');
});

it('is identified by its id, not its title', function () {
    $when = new DateTimeImmutable('2026-11-07T10:00:00Z');
    $one = Book::add(exampleBookId('000000000001'), Title::fromString('Dune'), $when);
    $two = Book::add(exampleBookId('000000000002'), Title::fromString('Dune'), $when);

    expect($one->title()->equals($two->title()))->toBeTrue()
        ->and($one->id()->equals($two->id()))->toBeFalse();
});

function exampleCategoryId(string $last = '000000000001'): CategoryId
{
    return CategoryId::fromString('0192b4d8-7a3c-7e1f-9b2a-'.$last);
}

function plainBook(): Book
{
    return Book::add(exampleBookId(), Title::fromString('Dune'), new DateTimeImmutable('2026-11-07T10:00:00Z'));
}

it('starts unread, with no ISBN, cover, or categories', function () {
    $book = plainBook();

    expect($book->depth())->toBe(Depth::NotYetRead)
        ->and($book->isbn())->toBeNull()
        ->and($book->hasIsbn())->toBeFalse()
        ->and($book->coverUrl())->toBeNull()
        ->and($book->categoryIds())->toBe([]);
});

it('can be retitled', function () {
    $book = plainBook();

    $book->retitle(Title::fromString('Dune Messiah'));

    expect($book->title()->toString())->toBe('Dune Messiah');
});

it('takes and gives up an ISBN and a cover', function () {
    $book = plainBook();
    $isbn = Isbn::fromString('978-0-306-40615-7');
    $cover = CoverUrl::fromString('https://example.com/dune.jpg');

    $book->assignIsbn($isbn);
    $book->changeCover($cover);

    expect($book->isbn()->equals($isbn))->toBeTrue()
        ->and($book->hasIsbn())->toBeTrue()
        ->and($book->coverUrl()->equals($cover))->toBeTrue();

    $book->assignIsbn(null);
    $book->changeCover(null);

    expect($book->isbn())->toBeNull()->and($book->coverUrl())->toBeNull();
});

it('keeps everything else when a wanted book moves to the shelf', function () {
    $isbn = Isbn::fromString('978-0-306-40615-7');
    $cover = CoverUrl::fromString('https://example.com/dune.jpg');
    $author = Author::fromString('Frank Herbert');
    $category = exampleCategoryId();
    $book = new Book(exampleBookId(), Title::fromString('Dune'), [$author], Status::Wanted, new DateTimeImmutable('2026-11-07T10:00:00Z'), $isbn, $cover, [$category], Depth::ReadPartAnalytically);

    $book->moveToShelf();

    expect($book->status())->toBe(Status::OnShelf)
        ->and($book->title()->toString())->toBe('Dune')
        ->and(authorNames($book))->toBe(['Frank Herbert'])
        ->and($book->isbn()->equals($isbn))->toBeTrue()
        ->and($book->coverUrl()->equals($cover))->toBeTrue()
        ->and($book->categoryIds())->toHaveCount(1)
        ->and($book->isIn($category))->toBeTrue()
        ->and($book->depth())->toBe(Depth::ReadPartAnalytically)
        ->and($book->addedAt()->format('c'))->toBe('2026-11-07T10:00:00+00:00');
});

it('moves in either direction, and moving to where it already is changes nothing', function () {
    $book = plainBook();

    $book->moveToShelf();
    expect($book->status())->toBe(Status::OnShelf);

    $book->moveToWishlist();
    expect($book->status())->toBe(Status::Wanted);

    $book->moveToWishlist();
    expect($book->status())->toBe(Status::Wanted);

    $book->moveToShelf();
    expect($book->status())->toBe(Status::OnShelf);
});

it('takes any depth at any time', function () {
    $book = plainBook();

    foreach ([4, 1, 0, 5] as $level) {
        $book->setDepth(Depth::from($level));
        expect($book->depth())->toBe(Depth::from($level));
    }
});

it('lets a wanted book hold a depth', function () {
    $book = Book::add(exampleBookId(), Title::fromString('Dune'), new DateTimeImmutable('2026-11-07T10:00:00Z'), Status::Wanted);

    $book->setDepth(Depth::Skimmed);

    expect($book->isWanted())->toBeTrue()->and($book->depth())->toBe(Depth::Skimmed);
});

it('holds a category once however often it is added', function () {
    $book = plainBook();

    $book->categorize(exampleCategoryId());
    $book->categorize(exampleCategoryId());

    expect($book->categoryIds())->toHaveCount(1)->and($book->isIn(exampleCategoryId()))->toBeTrue();
});

it('ignores removing a category it is not in', function () {
    $book = plainBook();
    $book->categorize(exampleCategoryId('000000000001'));

    $book->uncategorize(exampleCategoryId('000000000002'));

    expect($book->categoryIds())->toHaveCount(1);
});

it('keeps categories as a plain list after one is removed', function () {
    $book = plainBook();
    $a = exampleCategoryId('000000000001');
    $b = exampleCategoryId('000000000002');
    $book->categorize($a);
    $book->categorize($b);

    $book->uncategorize($a);

    expect(array_keys($book->categoryIds()))->toBe([0])
        ->and($book->categoryIds()[0]->equals($b))->toBeTrue()
        ->and($book->isIn($a))->toBeFalse();
});

it('drops repeated categories given to the constructor too', function () {
    $book = new Book(
        exampleBookId(),
        Title::fromString('Dune'),
        [],
        Status::OnShelf,
        new DateTimeImmutable('2026-11-07T10:00:00Z'),
        categoryIds: [exampleCategoryId('000000000001'), exampleCategoryId('000000000001'), exampleCategoryId('000000000002')],
    );

    expect(array_map(fn (CategoryId $id) => $id->toString(), $book->categoryIds()))
        ->toBe(['0192b4d8-7a3c-7e1f-9b2a-000000000001', '0192b4d8-7a3c-7e1f-9b2a-000000000002']);
});

it('starts with no summary, takes one, and gives it up', function () {
    $book = plainBook();
    expect($book->summary())->toBeNull();

    $summary = Summary::fromString('A science fiction novel about a desert planet.');
    $book->summarize($summary);
    expect($book->summary()->equals($summary))->toBeTrue();

    $book->summarize(null);
    expect($book->summary())->toBeNull();
});

it('starts with no reading notes, takes some, and gives them up', function () {
    $book = plainBook();
    expect($book->readingNotes())->toBeNull();

    $notes = ReadingNotes::fromString("## Unity\n\nA novel about a desert planet.");
    $book->writeNotes($notes);
    expect($book->readingNotes()->equals($notes))->toBeTrue();

    $book->writeNotes(null);
    expect($book->readingNotes())->toBeNull();
});

it('starts with no inspectional notes, takes some, and gives them up', function () {
    $book = plainBook();
    expect($book->inspectionalNotes())->toBeNull();

    $notes = InspectionalNotes::fromString("### The one thing\n\nA desert planet.");
    $book->writeInspectionalNotes($notes);
    expect($book->inspectionalNotes()->equals($notes))->toBeTrue()
        ->and($book->readingNotes())->toBeNull();

    $book->writeInspectionalNotes(null);
    expect($book->inspectionalNotes())->toBeNull();
});
