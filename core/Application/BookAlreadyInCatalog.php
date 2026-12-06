<?php

declare(strict_types=1);

namespace Bathys\Application;

use Bathys\Domain\Book\Book;
use Bathys\Domain\Book\Isbn;

/**
 * Raised when an add or an edit would give two books the same ISBN. It carries
 * the book already there so an adapter can point the person at it.
 */
final class BookAlreadyInCatalog extends \RuntimeException
{
    private function __construct(string $message, private readonly Book $existing)
    {
        parent::__construct($message);
    }

    public static function holding(Isbn $isbn, Book $existing): self
    {
        return new self(
            sprintf('The catalog already has a book with the ISBN %s: %s.', $isbn->toString(), $existing->title()->toString()),
            $existing,
        );
    }

    public function existing(): Book
    {
        return $this->existing;
    }
}
