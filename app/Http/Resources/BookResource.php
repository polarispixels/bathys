<?php

declare(strict_types=1);

namespace App\Http\Resources;

use Bathys\Domain\Book\Author;
use Bathys\Domain\Book\Book;
use Bathys\Domain\Category\CategoryId;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/**
 * One class serializes a book for both the web UI and the API (ADR-0008), so
 * the shape in contracts/openapi.yaml covers every path a book takes out.
 *
 * @property Book $resource
 */
final class BookResource extends JsonResource
{
    private bool $withNotes = true;

    /**
     * A book as it appears in a list: without its notes. Notes can run to tens
     * of thousands of characters and the shelf page is public, so a list
     * carries the facts of each book and a single-book response carries the notes.
     */
    public static function forList(Book $book): self
    {
        $resource = new self($book);
        $resource->withNotes = false;

        return $resource;
    }

    /**
     * @param  iterable<Book>  $books
     * @return list<array<string, mixed>>
     */
    public static function listOf(iterable $books): array
    {
        $resolved = [];
        foreach ($books as $book) {
            $resolved[] = self::forList($book)->resolve();
        }

        return $resolved;
    }

    /**
     * @return array{
     *     type: string,
     *     id: string,
     *     attributes: array<string, mixed>,
     *     relationships: array{categories: array{data: list<array{type: string, id: string}>}}
     * }
     */
    public function toArray(Request $request): array
    {
        $book = $this->resource;

        return [
            'type' => 'books',
            'id' => $book->id()->toString(),
            'attributes' => [
                'title' => $book->title()->toString(),
                'authors' => array_map(fn (Author $author): string => $author->toString(), $book->authors()),
                'isbn' => $book->isbn()?->toString(),
                'coverUrl' => $book->coverUrl()?->toString(),
                'status' => $book->status()->value,
                'depth' => $book->depth()->value,
                'summary' => $book->summary()?->toString(),
                ...($this->withNotes ? [
                    'readingNotes' => $book->readingNotes()?->toString(),
                    'inspectionalNotes' => $book->inspectionalNotes()?->toString(),
                ] : []),
                'addedAt' => $book->addedAt()->format(DATE_RFC3339),
            ],
            'relationships' => [
                'categories' => [
                    'data' => array_map(
                        fn (CategoryId $id): array => ['type' => 'categories', 'id' => $id->toString()],
                        $book->categoryIds(),
                    ),
                ],
            ],
        ];
    }
}
