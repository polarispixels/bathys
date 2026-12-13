<?php

declare(strict_types=1);

namespace App\Http\Web;

use Bathys\Domain\Book\Book;

/**
 * A lookup from a title written in a book's notes ([[Title]]) to the id of
 * the catalog book it names. It owns the matching rule, so the notes and the
 * catalog agree on what "the same title" means: case, curly versus straight
 * quotes, and runs of whitespace do not matter.
 */
final class BookTitles
{
    /** @var array<string, string> normalized title => book id */
    private array $ids = [];

    /** @param  iterable<Book>  $books */
    public function __construct(iterable $books = [])
    {
        foreach ($books as $book) {
            // The first book with a title wins, so a duplicate title cannot steal the link.
            $this->ids[self::normalize($book->title()->toString())] ??= $book->id()->toString();
        }
    }

    public function idFor(string $title): ?string
    {
        return $this->ids[self::normalize($title)] ?? null;
    }

    public static function normalize(string $title): string
    {
        $straight = strtr($title, [
            "\u{2018}" => "'", "\u{2019}" => "'", "\u{201A}" => "'", "\u{201B}" => "'",
            "\u{201C}" => '"', "\u{201D}" => '"', "\u{201E}" => '"', "\u{201F}" => '"',
        ]);

        return trim(preg_replace('/\s+/u', ' ', mb_strtolower($straight)) ?? '');
    }
}
