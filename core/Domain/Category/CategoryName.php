<?php

declare(strict_types=1);

namespace Bathys\Domain\Category;

use Bathys\Domain\Text;

/**
 * A category name, as a value object: it cannot exist blank or with stray
 * spacing, and "Fiction" and "fiction" are the same name. A plain string would
 * leave every caller to remember to compare ignoring case. The name keeps the
 * capitalization it was typed with; only equals() ignores case, by folding both
 * sides (a fuller lowercasing that also handles accents and special letters).
 */
final readonly class CategoryName
{
    public const MAX_LENGTH = 100;

    private function __construct(private string $value) {}

    public static function fromString(string $name): self
    {
        $normalized = Text::normalize($name);

        if ($normalized === '') {
            throw InvalidCategoryName::blank();
        }

        if (mb_strlen($normalized, 'UTF-8') > self::MAX_LENGTH) {
            throw InvalidCategoryName::tooLong(self::MAX_LENGTH);
        }

        return new self($normalized);
    }

    public function toString(): string
    {
        return $this->value;
    }

    public function equals(CategoryName $other): bool
    {
        return mb_convert_case($this->value, MB_CASE_FOLD, 'UTF-8') === mb_convert_case($other->value, MB_CASE_FOLD, 'UTF-8');
    }
}
