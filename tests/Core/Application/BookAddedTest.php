<?php

declare(strict_types=1);

use Bathys\Application\BookAdded;
use Bathys\Domain\Book\Book;
use Bathys\Domain\Book\BookId;
use Bathys\Domain\Book\Title;

it('carries the book and says whether it was moved from the wishlist', function () {
    $book = Book::add(BookId::fromString('00000000-0000-7000-8000-000000000001'), Title::fromString('Dune'), new DateTimeImmutable('2026-11-07T15:04:05+00:00'));

    expect(BookAdded::created($book)->book())->toBe($book)
        ->and(BookAdded::created($book)->wasMovedFromWishlist())->toBeFalse()
        ->and(BookAdded::movedFromWishlist($book)->wasMovedFromWishlist())->toBeTrue();
});
