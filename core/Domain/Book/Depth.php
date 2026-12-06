<?php

declare(strict_types=1);

namespace Bathys\Domain\Book;

/**
 * How deeply a book has been read, on Adler's levels: the heart of Bathys. An
 * enum rather than a bare number because there are exactly six levels, each
 * with a name and a meaning that the UI and the MCP server read from here.
 *
 * Depth::from(7) throws PHP's own ValueError on purpose. Adapters that take a
 * level from user input call tryFrom() and turn null into a validation error.
 */
enum Depth: int
{
    case NotYetRead = 0;
    case Skimmed = 1;
    case ReadSuperficially = 2;
    case ReadPartAnalytically = 3;
    case ReadAnalytically = 4;
    case ReadSyntopically = 5;

    public function label(): string
    {
        return match ($this) {
            self::NotYetRead => 'Not yet read',
            self::Skimmed => 'Inspected: skim',
            self::ReadSuperficially => 'Inspected: superficial read',
            self::ReadPartAnalytically => 'Analytical (partial)',
            self::ReadAnalytically => 'Analytical (complete)',
            self::ReadSyntopically => 'Syntopical',
        };
    }

    public function description(): string
    {
        return match ($this) {
            self::NotYetRead => 'Known to the catalog, not yet touched',
            self::Skimmed => "Adler's systematic skim: title, preface, contents, index, a few key chapters, the last pages",
            self::ReadSuperficially => 'Read straight through without stopping on hard parts',
            self::ReadPartAnalytically => 'Careful reading of part of the book',
            self::ReadAnalytically => 'Careful reading of the whole book',
            self::ReadSyntopically => 'Compared with other books on a shared question',
        };
    }
}
