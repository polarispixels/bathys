<?php

declare(strict_types=1);

namespace Bathys\Domain\Book;

use Bathys\Domain\Text;

/**
 * An author name, as a value object: two with the same text are the same, and one
 * cannot exist blank or with stray spacing. A plain string would let a blank
 * or messy value travel through the program until something broke far away.
 * Equality is exact (case-sensitive) after the text is cleaned up.
 */
final readonly class Author
{
    public const MAX_LENGTH = 200;

    private function __construct(private string $value) {}

    public static function fromString(string $author): self
    {
        $normalized = Text::normalize($author);

        if ($normalized === '') {
            throw InvalidAuthor::blank();
        }

        if (mb_strlen($normalized, 'UTF-8') > self::MAX_LENGTH) {
            throw InvalidAuthor::tooLong(self::MAX_LENGTH);
        }

        return new self($normalized);
    }

    public function toString(): string
    {
        return $this->value;
    }

    public function equals(Author $other): bool
    {
        return $this->value === $other->value;
    }
}
