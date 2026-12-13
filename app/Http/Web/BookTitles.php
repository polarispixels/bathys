<?php

declare(strict_types=1);

namespace App\Http\Web;

use Bathys\Domain\Book\Book;
use Bathys\Domain\Book\Title;

/**
 * A lookup from a title written in a book's notes ([[Title]]) to the id of
 * the catalog book it names. It applies one matching rule, so the notes and the
 * catalog agree on what "the same title" means. The rule itself lives in
 * Title::matchKey, shared with enrichment.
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
            $this->ids[Title::matchKey($book->title()->toString())] ??= $book->id()->toString();
        }
    }

    public function idFor(string $title): ?string
    {
        return $this->ids[Title::matchKey($title)] ?? null;
    }
}
