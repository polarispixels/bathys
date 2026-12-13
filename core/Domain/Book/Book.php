<?php

declare(strict_types=1);

namespace Bathys\Domain\Book;

use Bathys\Domain\Category\CategoryId;

/**
 * A book in Bathys: the entity the rest of the program is built around. Unlike
 * a value object it is identified by its id, not its fields, so two books can
 * share a title and a book can change while staying the same book. It is a
 * class with methods, not an array, so its rules live next to its data.
 */
final class Book
{
    /** @var list<Author> */
    private array $authors;

    /** @var list<CategoryId> */
    private array $categoryIds;

    private \DateTimeImmutable $addedAt;

    /**
     * @param  list<Author>  $authors
     * @param  list<CategoryId>  $categoryIds
     */
    public function __construct(
        private readonly BookId $id,
        private Title $title,
        array $authors,
        private Status $status,
        \DateTimeImmutable $addedAt,
        private ?Isbn $isbn = null,
        private ?CoverUrl $coverUrl = null,
        array $categoryIds = [],
        private Depth $depth = Depth::NotYetRead,
        private ?Summary $summary = null,
        private ?ReadingNotes $readingNotes = null,
        private ?InspectionalNotes $inspectionalNotes = null,
    ) {
        $this->authors = self::withoutRepeatedAuthors($authors);
        $this->categoryIds = self::withoutRepeatedCategories($categoryIds);
        // Store the instant in UTC so it does not depend on the caller's time zone.
        $this->addedAt = $addedAt->setTimezone(new \DateTimeZone('UTC'));
    }

    /** The common path: a title and a moment, on the shelf unless said otherwise. */
    public static function add(BookId $id, Title $title, \DateTimeImmutable $addedAt, Status $status = Status::OnShelf): self
    {
        return new self($id, $title, [], $status, $addedAt);
    }

    /** Replaces the author list. Order is kept; an author listed twice is kept once. */
    public function creditAuthors(Author ...$authors): void
    {
        $this->authors = self::withoutRepeatedAuthors(array_values($authors));
    }

    /** Gives the book a new title; the id stays, so it is the same book. */
    public function retitle(Title $title): void
    {
        $this->title = $title;
    }

    /** Sets the ISBN, or clears it with null. A book may have none. */
    public function assignIsbn(?Isbn $isbn): void
    {
        $this->isbn = $isbn;
    }

    /** Sets the cover address, or clears it with null. A book may have none. */
    public function changeCover(?CoverUrl $coverUrl): void
    {
        $this->coverUrl = $coverUrl;
    }

    /** Sets the summary, or clears it with null. A book may have none. */
    public function summarize(?Summary $summary): void
    {
        $this->summary = $summary;
    }

    /** Sets the reading notes, or clears them with null. A book may have none. */
    public function writeNotes(?ReadingNotes $readingNotes): void
    {
        $this->readingNotes = $readingNotes;
    }

    /** Sets the inspectional notes, or clears them with null. A book may have none. */
    public function writeInspectionalNotes(?InspectionalNotes $inspectionalNotes): void
    {
        $this->inspectionalNotes = $inspectionalNotes;
    }

    /** Moves the book to the shelf; everything else about it is untouched. Already there is fine. */
    public function moveToShelf(): void
    {
        $this->status = Status::OnShelf;
    }

    /** Moves the book to the wishlist; everything else about it is untouched. Already there is fine. */
    public function moveToWishlist(): void
    {
        $this->status = Status::Wanted;
    }

    /** Puts the book in a category. A book is in a category once, however often it is added. */
    public function categorize(CategoryId $id): void
    {
        if (! $this->isIn($id)) {
            $this->categoryIds[] = $id;
        }
    }

    /** Takes the book out of a category. Removing one it is not in does nothing. */
    public function uncategorize(CategoryId $id): void
    {
        $this->categoryIds = array_values(array_filter(
            $this->categoryIds,
            static fn (CategoryId $existing): bool => ! $existing->equals($id),
        ));
    }

    /**
     * Records how deeply the book has been read. Named "set" because the spec
     * says depth is set directly, to any level at any time, with no history
     * behind it. Shelf and wishlist books alike may hold a depth.
     */
    public function setDepth(Depth $depth): void
    {
        $this->depth = $depth;
    }

    public function id(): BookId
    {
        return $this->id;
    }

    public function title(): Title
    {
        return $this->title;
    }

    /** @return list<Author> */
    public function authors(): array
    {
        return $this->authors;
    }

    public function status(): Status
    {
        return $this->status;
    }

    public function addedAt(): \DateTimeImmutable
    {
        return $this->addedAt;
    }

    public function isbn(): ?Isbn
    {
        return $this->isbn;
    }

    public function hasIsbn(): bool
    {
        return $this->isbn !== null;
    }

    public function coverUrl(): ?CoverUrl
    {
        return $this->coverUrl;
    }

    /** @return list<CategoryId> */
    public function categoryIds(): array
    {
        return $this->categoryIds;
    }

    public function isIn(CategoryId $id): bool
    {
        foreach ($this->categoryIds as $existing) {
            if ($existing->equals($id)) {
                return true;
            }
        }

        return false;
    }

    public function depth(): Depth
    {
        return $this->depth;
    }

    public function summary(): ?Summary
    {
        return $this->summary;
    }

    public function readingNotes(): ?ReadingNotes
    {
        return $this->readingNotes;
    }

    public function inspectionalNotes(): ?InspectionalNotes
    {
        return $this->inspectionalNotes;
    }

    public function isOnShelf(): bool
    {
        return $this->status === Status::OnShelf;
    }

    public function isWanted(): bool
    {
        return $this->status === Status::Wanted;
    }

    /**
     * @param  list<CategoryId>  $ids
     * @return list<CategoryId>
     */
    private static function withoutRepeatedCategories(array $ids): array
    {
        $kept = [];
        foreach ($ids as $id) {
            foreach ($kept as $existing) {
                if ($existing->equals($id)) {
                    continue 2;
                }
            }
            $kept[] = $id;
        }

        return $kept;
    }

    /**
     * @param  list<Author>  $authors
     * @return list<Author>
     */
    private static function withoutRepeatedAuthors(array $authors): array
    {
        $kept = [];
        foreach ($authors as $author) {
            foreach ($kept as $existing) {
                if ($existing->equals($author)) {
                    continue 2;
                }
            }
            $kept[] = $author;
        }

        return $kept;
    }
}
