<?php

declare(strict_types=1);

namespace Bathys\Domain\Category;

use Bathys\Domain\InvalidId;

/**
 * The identity of a category. A category keeps its id when it is renamed, and
 * books point at the id, so a rename never leaves a book with a stale name. A
 * class keeps a category id from being mixed up with a book id or any other
 * string. It checks only the shape of a UUID; it does not make ids. The pattern
 * is anchored with \A and \z because $ would also match before a trailing newline.
 */
final readonly class CategoryId
{
    private function __construct(private string $value) {}

    public static function fromString(string $id): self
    {
        if (preg_match('/\A[0-9a-f]{8}-[0-9a-f]{4}-[0-9a-f]{4}-[0-9a-f]{4}-[0-9a-f]{12}\z/i', $id) !== 1) {
            throw InvalidId::notAUuid($id);
        }

        return new self(strtolower($id));
    }

    public function toString(): string
    {
        return $this->value;
    }

    public function equals(CategoryId $other): bool
    {
        return $this->value === $other->value;
    }
}
