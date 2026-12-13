<?php

declare(strict_types=1);

namespace Bathys\Application;

use Bathys\Domain\Book\Author;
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
 * A partial change to a book: only the parts that were set are applied.
 *
 * "Not sent" and "sent as null" must differ for the ISBN, the cover, the summary,
 * the reading notes, and the inspectional notes:
 * leaving the ISBN out keeps it, sending null clears it. A nullable property
 * cannot say both, so each of those five parts has a flag that is true once
 * its `with` method has been called, whatever value it was given. The other
 * parts cannot be null, so a null property already means "not sent". An empty
 * category list is a real value (empty the categories), so categories use
 * null for "not sent" and an array, possibly empty, for "sent".
 *
 * Immutable: each `with` method returns a copy, so a half-built change can
 * be passed around without anything else altering it.
 */
final class BookChanges
{
    private ?Title $title = null;

    /** @var list<Author>|null */
    private ?array $authors = null;

    private bool $isbnSent = false;

    private ?Isbn $isbn = null;

    private bool $coverUrlSent = false;

    private ?CoverUrl $coverUrl = null;

    private bool $summarySent = false;

    private ?Summary $summary = null;

    private bool $readingNotesSent = false;

    private ?ReadingNotes $readingNotes = null;

    private bool $inspectionalNotesSent = false;

    private ?InspectionalNotes $inspectionalNotes = null;

    private ?Status $status = null;

    private ?Depth $depth = null;

    /** @var list<CategoryId>|null */
    private ?array $categoryIds = null;

    private function __construct() {}

    public static function none(): self
    {
        return new self;
    }

    public function withTitle(Title $title): self
    {
        $copy = clone $this;
        $copy->title = $title;

        return $copy;
    }

    /** @param  list<Author>  $authors */
    public function withAuthors(array $authors): self
    {
        $copy = clone $this;
        $copy->authors = $authors;

        return $copy;
    }

    /** Null clears the ISBN; not calling this keeps it. */
    public function withIsbn(?Isbn $isbn): self
    {
        $copy = clone $this;
        $copy->isbnSent = true;
        $copy->isbn = $isbn;

        return $copy;
    }

    /** Null clears the cover; not calling this keeps it. */
    public function withCoverUrl(?CoverUrl $coverUrl): self
    {
        $copy = clone $this;
        $copy->coverUrlSent = true;
        $copy->coverUrl = $coverUrl;

        return $copy;
    }

    /** Null clears the summary; not calling this keeps it. */
    public function withSummary(?Summary $summary): self
    {
        $copy = clone $this;
        $copy->summarySent = true;
        $copy->summary = $summary;

        return $copy;
    }

    /** Null clears the reading notes; not calling this keeps them. */
    public function withReadingNotes(?ReadingNotes $readingNotes): self
    {
        $copy = clone $this;
        $copy->readingNotesSent = true;
        $copy->readingNotes = $readingNotes;

        return $copy;
    }

    /** Null clears the inspectional notes; not calling this keeps them. */
    public function withInspectionalNotes(?InspectionalNotes $inspectionalNotes): self
    {
        $copy = clone $this;
        $copy->inspectionalNotesSent = true;
        $copy->inspectionalNotes = $inspectionalNotes;

        return $copy;
    }

    public function withStatus(Status $status): self
    {
        $copy = clone $this;
        $copy->status = $status;

        return $copy;
    }

    public function withDepth(Depth $depth): self
    {
        $copy = clone $this;
        $copy->depth = $depth;

        return $copy;
    }

    /**
     * The whole new category list. An empty list empties the categories.
     *
     * @param  list<CategoryId>  $categoryIds
     */
    public function withCategories(array $categoryIds): self
    {
        $copy = clone $this;
        $copy->categoryIds = $categoryIds;

        return $copy;
    }

    public function isEmpty(): bool
    {
        return $this->title === null
            && $this->authors === null
            && ! $this->isbnSent
            && ! $this->coverUrlSent
            && ! $this->summarySent
            && ! $this->readingNotesSent
            && ! $this->inspectionalNotesSent
            && $this->status === null
            && $this->depth === null
            && $this->categoryIds === null;
    }

    public function title(): ?Title
    {
        return $this->title;
    }

    /** @return list<Author>|null Null when authors were not sent. */
    public function authors(): ?array
    {
        return $this->authors;
    }

    public function changesIsbn(): bool
    {
        return $this->isbnSent;
    }

    public function isbn(): ?Isbn
    {
        return $this->isbn;
    }

    public function changesCoverUrl(): bool
    {
        return $this->coverUrlSent;
    }

    public function coverUrl(): ?CoverUrl
    {
        return $this->coverUrl;
    }

    public function changesSummary(): bool
    {
        return $this->summarySent;
    }

    public function summary(): ?Summary
    {
        return $this->summary;
    }

    public function changesReadingNotes(): bool
    {
        return $this->readingNotesSent;
    }

    public function readingNotes(): ?ReadingNotes
    {
        return $this->readingNotes;
    }

    public function changesInspectionalNotes(): bool
    {
        return $this->inspectionalNotesSent;
    }

    public function inspectionalNotes(): ?InspectionalNotes
    {
        return $this->inspectionalNotes;
    }

    public function status(): ?Status
    {
        return $this->status;
    }

    public function depth(): ?Depth
    {
        return $this->depth;
    }

    /** @return list<CategoryId>|null Null when categories were not sent; an empty list means "none". */
    public function categoryIds(): ?array
    {
        return $this->categoryIds;
    }
}
