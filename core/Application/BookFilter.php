<?php

declare(strict_types=1);

namespace Bathys\Application;

use Bathys\Domain\Book\Author;
use Bathys\Domain\Book\Book;
use Bathys\Domain\Book\Depth;
use Bathys\Domain\Category\CategoryId;
use Bathys\Domain\Text;

/**
 * Which books a list should keep. Every part is optional and the parts combine
 * with "and"; a filter with no parts matches every book.
 *
 * The text is cleaned with Text::normalize(), so a composed and a decomposed
 * accent match. It is found with str_contains on lowercased strings, never a
 * pattern, so characters like "." or "%" mean themselves.
 */
final readonly class BookFilter
{
    private string $text;

    public function __construct(
        private ?CategoryId $category = null,
        private ?Depth $depth = null,
        private ?Author $author = null,
        ?string $text = null,
    ) {
        $this->text = mb_strtolower(Text::normalize($text ?? ''));
    }

    public function matches(Book $book): bool
    {
        return $this->matchesCategory($book)
            && ($this->depth === null || $book->depth() === $this->depth)
            && $this->matchesAuthor($book)
            && $this->matchesText($book);
    }

    private function matchesCategory(Book $book): bool
    {
        return $this->category === null || $book->isIn($this->category);
    }

    private function matchesAuthor(Book $book): bool
    {
        if ($this->author === null) {
            return true;
        }

        foreach ($book->authors() as $author) {
            if ($author->equals($this->author)) {
                return true;
            }
        }

        return false;
    }

    private function matchesText(Book $book): bool
    {
        if ($this->text === '') {
            return true;
        }

        if (str_contains(mb_strtolower($book->title()->toString()), $this->text)) {
            return true;
        }

        foreach ($book->authors() as $author) {
            if (str_contains(mb_strtolower($author->toString()), $this->text)) {
                return true;
            }
        }

        return false;
    }
}
