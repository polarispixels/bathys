<?php

declare(strict_types=1);

namespace Bathys\Application;

use Bathys\Domain\Book\Author;
use Bathys\Domain\Book\Book;
use Bathys\Domain\Book\BookId;
use Bathys\Domain\Book\CoverUrl;
use Bathys\Domain\Book\Isbn;
use Bathys\Domain\Book\Title;
use Bathys\Ports\BookRepository;

/**
 * Replaces the four descriptive fields of a book together. Status, depth,
 * categories, and the added time are not touched. An adapter that receives
 * only part of a change loads the book and fills in the rest before calling.
 */
final class EditBook
{
    public function __construct(private BookRepository $books) {}

    /**
     * @param  list<Author>  $authors
     */
    public function execute(BookId $id, Title $title, array $authors, ?Isbn $isbn, ?CoverUrl $coverUrl): Book
    {
        $book = $this->books->find($id) ?? throw BookNotFound::withId($id);

        if ($isbn !== null) {
            foreach ($this->books->all() as $other) {
                if (! $other->id()->equals($id) && $other->isbn()?->equals($isbn) === true) {
                    throw BookAlreadyInCatalog::holding($isbn, $other);
                }
            }
        }

        $book->retitle($title);
        $book->creditAuthors(...$authors);
        $book->assignIsbn($isbn);
        $book->changeCover($coverUrl);

        $this->books->save($book);

        return $book;
    }
}
