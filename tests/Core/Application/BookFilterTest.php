<?php

declare(strict_types=1);

use Bathys\Application\BookFilter;
use Bathys\Domain\Book\Author;
use Bathys\Domain\Book\Book;
use Bathys\Domain\Book\BookId;
use Bathys\Domain\Book\Depth;
use Bathys\Domain\Book\Title;
use Bathys\Domain\Category\CategoryId;

function filterTestBook(string $title, string ...$authors): Book
{
    $book = Book::add(
        BookId::fromString('00000000-0000-7000-8000-000000000001'),
        Title::fromString($title),
        new DateTimeImmutable('2026-11-07T15:04:05+00:00'),
    );
    $book->creditAuthors(...array_map(Author::fromString(...), $authors));

    return $book;
}

const FILTER_TEST_CATEGORY = '00000000-0000-7000-8000-0000000000c1';

it('matches everything when empty', function () {
    expect((new BookFilter)->matches(filterTestBook('Dune')))->toBeTrue();
});

it('matches by category', function () {
    $book = filterTestBook('Dune');
    $book->categorize(CategoryId::fromString(FILTER_TEST_CATEGORY));

    expect((new BookFilter(category: CategoryId::fromString(FILTER_TEST_CATEGORY)))->matches($book))->toBeTrue()
        ->and((new BookFilter(category: CategoryId::fromString('00000000-0000-7000-8000-0000000000c2')))->matches($book))->toBeFalse();
});

it('matches by depth', function () {
    $book = filterTestBook('Dune');
    $book->setDepth(Depth::Skimmed);

    expect((new BookFilter(depth: Depth::Skimmed))->matches($book))->toBeTrue()
        ->and((new BookFilter(depth: Depth::ReadAnalytically))->matches($book))->toBeFalse();
});

it('matches an author by exact name', function () {
    $filter = new BookFilter(author: Author::fromString('Gino Wickman'));

    expect($filter->matches(filterTestBook('Traction', 'Gino Wickman')))->toBeTrue()
        ->and($filter->matches(filterTestBook('Traction', 'Gino Wickman Jr.')))->toBeFalse();
});

it('finds text in the title, ignoring case', function () {
    expect((new BookFilter(text: 'great'))->matches(filterTestBook('Good to Great')))->toBeTrue();
});

it('finds text in an author\'s name', function () {
    expect((new BookFilter(text: 'COLLINS'))->matches(filterTestBook('Good to Great', 'Jim Collins')))->toBeTrue();
});

it('ignores accent form in text', function () {
    expect((new BookFilter(text: "E\u{0301}conomie"))->matches(filterTestBook("\u{00C9}conomie")))->toBeTrue();
});

it('ignores case in text beyond ASCII', function () {
    expect((new BookFilter(text: "\u{00E9}conomie"))->matches(filterTestBook("\u{00C9}conomie")))->toBeTrue();
});

it('treats pattern characters as plain text', function () {
    expect((new BookFilter(text: '.'))->matches(filterTestBook('Dune')))->toBeFalse()
        ->and((new BookFilter(text: '%'))->matches(filterTestBook('Dune')))->toBeFalse()
        ->and((new BookFilter(text: '(2nd'))->matches(filterTestBook('Traction (2nd Edition)')))->toBeTrue();
});

it('treats blank text as no filter', function () {
    expect((new BookFilter(text: '   '))->matches(filterTestBook('Dune')))->toBeTrue();
});

it('needs every part to match', function () {
    $book = filterTestBook('Dune');
    $book->categorize(CategoryId::fromString(FILTER_TEST_CATEGORY));
    $book->setDepth(Depth::Skimmed);

    $filter = new BookFilter(category: CategoryId::fromString(FILTER_TEST_CATEGORY), depth: Depth::ReadAnalytically);

    expect($filter->matches($book))->toBeFalse();
});
