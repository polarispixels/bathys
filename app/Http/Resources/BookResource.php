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
    /**
     * @return array{
     *     type: string,
     *     id: string,
     *     attributes: array{title: string, authors: list<string>, isbn: ?string, coverUrl: ?string, status: string, depth: int, summary: ?string, readingNotes: ?string, inspectionalNotes: ?string, addedAt: string},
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
                'readingNotes' => $book->readingNotes()?->toString(),
                'inspectionalNotes' => $book->inspectionalNotes()?->toString(),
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
