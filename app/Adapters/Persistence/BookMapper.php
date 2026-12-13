<?php

declare(strict_types=1);

namespace App\Adapters\Persistence;

use App\Models\BookRecord;
use App\Models\CategoryRecord;
use Bathys\Domain\Book\Author;
use Bathys\Domain\Book\Book;
use Bathys\Domain\Book\BookId;
use Bathys\Domain\Book\CoverUrl;
use Bathys\Domain\Book\Depth;
use Bathys\Domain\Book\InspectionalNotes;
use Bathys\Domain\Book\Isbn;
use Bathys\Domain\Book\ReadingNotes;
use Bathys\Domain\Book\Status;
use Bathys\Domain\Book\Summary;
use Bathys\Domain\Book\Title;
use Bathys\Domain\Category\CategoryId;

/**
 * Translates between the domain's Book and the database's BookRecord.
 *
 * Why it exists (ADR-0004): the core must not know about Eloquent, and the
 * table must not dictate the shape of the domain. This is the one place that
 * knows both, so a change to either side stays in this file.
 */
final class BookMapper
{
    /**
     * Reads category ids from the record's loaded `categories` relationship,
     * so the caller must have loaded it (the repository always does).
     */
    public function toDomain(BookRecord $record): Book
    {
        $authors = array_map(
            static fn (string $name): Author => Author::fromString($name),
            $record->authors,
        );

        // Id order: the database does not store the order a book's categories were added in.
        $categoryIds = array_values($record->categories
            ->sortBy('id')
            ->map(static fn (CategoryRecord $category): CategoryId => CategoryId::fromString($category->id))
            ->all());

        return new Book(
            BookId::fromString($record->id),
            Title::fromString($record->title),
            $authors,
            Status::from($record->status),
            $record->added_at,
            $record->isbn === null ? null : Isbn::fromString($record->isbn),
            $record->cover_url === null ? null : CoverUrl::fromString($record->cover_url),
            $categoryIds,
            Depth::from($record->depth),
            $record->summary === null ? null : Summary::fromString($record->summary),
            $record->reading_notes === null ? null : ReadingNotes::fromString($record->reading_notes),
            $record->inspectional_notes === null ? null : InspectionalNotes::fromString($record->inspectional_notes),
        );
    }

    public function fill(BookRecord $record, Book $book): BookRecord
    {
        $record->fill([
            'title' => $book->title()->toString(),
            'authors' => array_map(static fn (Author $a): string => $a->toString(), $book->authors()),
            'status' => $book->status()->value,
            'added_at' => $book->addedAt(),
            'isbn' => $book->isbn()?->toString(),
            'cover_url' => $book->coverUrl()?->toString(),
            'depth' => $book->depth()->value,
            'summary' => $book->summary()?->toString(),
            'reading_notes' => $book->readingNotes()?->toString(),
            'inspectional_notes' => $book->inspectionalNotes()?->toString(),
        ]);

        return $record;
    }
}
