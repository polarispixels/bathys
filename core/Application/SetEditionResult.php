<?php

declare(strict_types=1);

namespace Bathys\Application;

use Bathys\Domain\Book\Book;

/** The book after its edition was set, and whether its cover was replaced by that edition's cover. */
final readonly class SetEditionResult
{
    public function __construct(
        public Book $book,
        public bool $coverReplaced,
    ) {}
}
