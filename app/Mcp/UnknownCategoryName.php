<?php

declare(strict_types=1);

namespace App\Mcp;

/** A tool was given a category name the catalog does not have. Tools never create categories. */
final class UnknownCategoryName extends \RuntimeException
{
    /** @param list<string> $existing */
    public static function named(string $name, array $existing): self
    {
        return new self(sprintf(
            'There is no category named "%s". Existing categories: %s. Use one of these names; a category cannot be created here.',
            $name,
            $existing === [] ? '(none)' : implode(', ', $existing),
        ));
    }
}
