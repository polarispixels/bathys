<?php

declare(strict_types=1);

use Bathys\Application\BookAlreadyInCatalog;
use Bathys\Application\BookNotFound;
use Bathys\Application\SetEdition;
use Bathys\Domain\Book\Book;
use Bathys\Domain\Book\BookId;
use Bathys\Domain\Book\CoverUrl;
use Bathys\Domain\Book\Isbn;
use Bathys\Domain\Book\Title;
use Tests\Doubles\FakeCoverLibrary;
use Tests\Doubles\InMemoryBookRepository;

const EDITION_BOOK = '00000000-0000-7000-8000-000000000001';
const EDITION_ISBN = '9780451205360';

function editionBook(?string $cover = 'https://bathys.test/storage/covers/old.jpg'): Book
{
    $book = Book::add(BookId::fromString(EDITION_BOOK), Title::fromString('The Richest Man in Babylon'), new DateTimeImmutable('2026-12-08T10:00:00+00:00'));
    $book->changeCover($cover === null ? null : CoverUrl::fromString($cover));

    return $book;
}

function editionSetup(Book $book, ?CoverUrl $isbnCover): array
{
    $books = new InMemoryBookRepository;
    $books->save($book);
    $covers = new FakeCoverLibrary(isbnCover: $isbnCover);

    return [new SetEdition($books, $covers), $books, $covers];
}

it('sets the ISBN and replaces the cover with that edition\'s cover', function () {
    [$setEdition, $books, $covers] = editionSetup(editionBook(), CoverUrl::fromString('https://bathys.test/storage/covers/new.jpg'));

    $result = $setEdition->execute(BookId::fromString(EDITION_BOOK), Isbn::fromString(EDITION_ISBN));

    $saved = $books->find(BookId::fromString(EDITION_BOOK));
    expect($result->coverReplaced)->toBeTrue()
        ->and($saved->isbn()->toString())->toBe(EDITION_ISBN)
        ->and($saved->coverUrl()->toString())->toBe('https://bathys.test/storage/covers/new.jpg')
        ->and($covers->discarded)->toHaveCount(1)
        ->and($covers->discarded[0]->toString())->toBe('https://bathys.test/storage/covers/old.jpg');
});

it('keeps the old cover and says so when the edition has none', function () {
    [$setEdition, $books, $covers] = editionSetup(editionBook(), null);

    $result = $setEdition->execute(BookId::fromString(EDITION_BOOK), Isbn::fromString(EDITION_ISBN));

    $saved = $books->find(BookId::fromString(EDITION_BOOK));
    expect($result->coverReplaced)->toBeFalse()
        ->and($saved->isbn()->toString())->toBe(EDITION_ISBN)
        ->and($saved->coverUrl()->toString())->toBe('https://bathys.test/storage/covers/old.jpg')
        ->and($covers->discarded)->toBe([]);
});

it('does not discard the old file when the new cover has the same address', function () {
    [$setEdition, , $covers] = editionSetup(editionBook(), CoverUrl::fromString('https://bathys.test/storage/covers/old.jpg'));

    $result = $setEdition->execute(BookId::fromString(EDITION_BOOK), Isbn::fromString(EDITION_ISBN));

    expect($result->coverReplaced)->toBeTrue()
        ->and($covers->discarded)->toBe([]);
});

it('discards nothing when the book had no cover', function () {
    [$setEdition, , $covers] = editionSetup(editionBook(null), CoverUrl::fromString('https://bathys.test/storage/covers/new.jpg'));

    $setEdition->execute(BookId::fromString(EDITION_BOOK), Isbn::fromString(EDITION_ISBN));

    expect($covers->discarded)->toBe([]);
});

it('refuses an ISBN another book holds, before any lookup or change', function () {
    [$setEdition, $books, $covers] = editionSetup(editionBook(), CoverUrl::fromString('https://bathys.test/storage/covers/new.jpg'));
    $other = Book::add(BookId::fromString('00000000-0000-7000-8000-000000000002'), Title::fromString('Other'), new DateTimeImmutable('2026-12-08T10:00:00+00:00'));
    $other->assignIsbn(Isbn::fromString(EDITION_ISBN));
    $books->save($other);

    expect(fn () => $setEdition->execute(BookId::fromString(EDITION_BOOK), Isbn::fromString(EDITION_ISBN)))
        ->toThrow(BookAlreadyInCatalog::class);
    expect($covers->isbnCalls)->toBe(0)
        ->and($books->find(BookId::fromString(EDITION_BOOK))->isbn())->toBeNull();
});

it('refuses a book that does not exist', function () {
    [$setEdition] = editionSetup(editionBook(), null);

    expect(fn () => $setEdition->execute(BookId::fromString('00000000-0000-7000-8000-000000000009'), Isbn::fromString(EDITION_ISBN)))
        ->toThrow(BookNotFound::class);
});

it('discards the old cover only after the book is saved', function () {
    $books = new InMemoryBookRepository;
    $books->save(editionBook());
    $seenWhenDiscarding = null;
    $covers = new FakeCoverLibrary(
        isbnCover: CoverUrl::fromString('https://bathys.test/storage/covers/new.jpg'),
        onDiscard: function () use ($books, &$seenWhenDiscarding) {
            $seenWhenDiscarding = $books->find(BookId::fromString(EDITION_BOOK))->coverUrl()->toString();
        },
    );

    (new SetEdition($books, $covers))->execute(BookId::fromString(EDITION_BOOK), Isbn::fromString(EDITION_ISBN));

    expect($seenWhenDiscarding)->toBe('https://bathys.test/storage/covers/new.jpg');
});

it('accepts the ISBN the book already has', function () {
    $book = editionBook();
    $book->assignIsbn(Isbn::fromString(EDITION_ISBN));
    [$setEdition, $books] = editionSetup($book, CoverUrl::fromString('https://bathys.test/storage/covers/new.jpg'));

    $result = $setEdition->execute(BookId::fromString(EDITION_BOOK), Isbn::fromString(EDITION_ISBN));

    expect($result->coverReplaced)->toBeTrue()
        ->and($books->find(BookId::fromString(EDITION_BOOK))->isbn()->toString())->toBe(EDITION_ISBN);
});
