<?php

declare(strict_types=1);

namespace Tests\Shared;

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
use Bathys\Ports\BookRepository;

/**
 * One set of tests that every BookRepository must pass. The in-memory double
 * and the database repository each use this trait, so they cannot drift apart:
 * if the double behaves one way and the real thing another, a test here fails.
 * It uses only PHPUnit assertions, so it runs with or without the framework.
 */
trait BookRepositoryContract
{
    abstract protected function makeRepository(): BookRepository;

    /** A real database refuses a link to a category that is not stored; the in-memory double does not care. */
    abstract protected function ensureCategoryExists(CategoryId $id): void;

    public function test_a_saved_shelf_book_is_listed_with_every_field_intact(): void
    {
        $repository = $this->makeRepository();
        $id = BookId::fromString('00000000-0000-7000-8000-0000000000aa');
        $book = Book::add($id, Title::fromString('Good to Great'), new \DateTimeImmutable('2026-11-07T15:04:05+00:00'));
        $book->creditAuthors(Author::fromString('Jim Collins'), Author::fromString('Morten Hansen'));

        $repository->save($book);

        $listed = $repository->all();
        $this->assertCount(1, $listed);
        $this->assertTrue($listed[0]->id()->equals($id));
        $this->assertSame('Good to Great', $listed[0]->title()->toString());
        $this->assertSame(
            ['Jim Collins', 'Morten Hansen'],
            array_map(static fn (Author $a): string => $a->toString(), $listed[0]->authors()),
        );
        $this->assertSame(Status::OnShelf, $listed[0]->status());
        $this->assertSame($book->addedAt()->getTimestamp(), $listed[0]->addedAt()->getTimestamp());
        $this->assertSame('UTC', $listed[0]->addedAt()->getTimezone()->getName());
    }

    public function test_a_wanted_book_keeps_its_status(): void
    {
        $repository = $this->makeRepository();
        $id = BookId::fromString('00000000-0000-7000-8000-0000000000ab');
        $repository->save(Book::add(
            $id,
            Title::fromString('Thinking, Fast and Slow'),
            new \DateTimeImmutable('2026-11-07T15:04:05+00:00'),
            Status::Wanted,
        ));

        $this->assertSame(Status::Wanted, $repository->find($id)?->status());
    }

    public function test_a_saved_book_can_be_found_by_its_id(): void
    {
        $repository = $this->makeRepository();
        $id = BookId::fromString('00000000-0000-7000-8000-0000000000b1');
        $book = Book::add($id, Title::fromString('Dune'), new \DateTimeImmutable('2026-11-07T15:04:05+00:00'));
        $book->creditAuthors(Author::fromString('Frank Herbert'));
        $repository->save($book);

        $found = $repository->find($id);

        $this->assertNotNull($found);
        $this->assertTrue($found->id()->equals($id));
        $this->assertSame('Dune', $found->title()->toString());
        $this->assertSame(['Frank Herbert'], array_map(static fn (Author $a): string => $a->toString(), $found->authors()));
        $this->assertSame(Status::OnShelf, $found->status());
        $this->assertSame($book->addedAt()->getTimestamp(), $found->addedAt()->getTimestamp());
    }

    public function test_an_unknown_id_finds_nothing(): void
    {
        $this->assertNull($this->makeRepository()->find(BookId::fromString('00000000-0000-7000-8000-0000000000b2')));
    }

    public function test_a_removed_book_is_gone(): void
    {
        $repository = $this->makeRepository();
        $id = BookId::fromString('00000000-0000-7000-8000-0000000000b3');
        $repository->save(Book::add($id, Title::fromString('Dune'), new \DateTimeImmutable('2026-11-07T15:04:05+00:00')));

        $repository->remove($id);

        $this->assertNull($repository->find($id));
        $this->assertSame([], $repository->all());
    }

    public function test_removing_an_unknown_id_is_harmless(): void
    {
        $repository = $this->makeRepository();

        $repository->remove(BookId::fromString('00000000-0000-7000-8000-0000000000b4'));

        $this->assertSame([], $repository->all());
    }

    public function test_all_returns_books_of_both_statuses(): void
    {
        $repository = $this->makeRepository();
        $at = new \DateTimeImmutable('2026-11-07T15:04:05+00:00');
        $repository->save(Book::add(BookId::fromString('00000000-0000-7000-8000-0000000000b5'), Title::fromString('Dune'), $at));
        $repository->save(Book::add(BookId::fromString('00000000-0000-7000-8000-0000000000b6'), Title::fromString('Emma'), $at, Status::Wanted));

        $this->assertCount(2, $repository->all());
    }

    public function test_an_unsaved_change_is_not_stored(): void
    {
        $repository = $this->makeRepository();
        $id = BookId::fromString('00000000-0000-7000-8000-0000000000b7');
        $original = Book::add($id, Title::fromString('Dune'), new \DateTimeImmutable('2026-11-07T15:04:05+00:00'));
        $repository->save($original);

        $repository->find($id)?->retitle(Title::fromString('Changed'));
        $original->retitle(Title::fromString('Also changed'));
        $repository->all()[0]->retitle(Title::fromString('Changed through all'));

        $this->assertSame('Dune', $repository->find($id)?->title()->toString());
        $this->assertSame('Dune', $repository->all()[0]->title()->toString());
    }

    public function test_saving_the_same_id_again_updates_instead_of_duplicating(): void
    {
        $repository = $this->makeRepository();
        $id = BookId::fromString('00000000-0000-7000-8000-0000000000ac');
        $at = new \DateTimeImmutable('2026-11-07T15:04:05+00:00');
        $repository->save(Book::add($id, Title::fromString('Good to Great'), $at));

        $changed = Book::add($id, Title::fromString('Good to Great'), $at);
        $changed->creditAuthors(Author::fromString('Jim Collins'));
        $repository->save($changed);

        $listed = $repository->all();
        $this->assertCount(1, $listed);
        $this->assertSame(['Jim Collins'], array_map(static fn (Author $a): string => $a->toString(), $listed[0]->authors()));
    }

    public function test_an_empty_repository_lists_nothing(): void
    {
        $this->assertSame([], $this->makeRepository()->all());
    }

    public function test_two_books_with_the_same_title_are_both_listed(): void
    {
        $repository = $this->makeRepository();
        $at = new \DateTimeImmutable('2026-11-07T15:04:05+00:00');
        $repository->save(Book::add(BookId::fromString('00000000-0000-7000-8000-0000000000ad'), Title::fromString('Dune'), $at));
        $repository->save(Book::add(BookId::fromString('00000000-0000-7000-8000-0000000000ae'), Title::fromString('Dune'), $at));

        $this->assertCount(2, $repository->all());
    }

    public function test_isbn_cover_and_depth_survive_a_save(): void
    {
        $repository = $this->makeRepository();
        $id = BookId::fromString('00000000-0000-7000-8000-0000000000c1');
        $book = Book::add($id, Title::fromString('Dune'), new \DateTimeImmutable('2026-11-07T15:04:05+00:00'));
        $book->assignIsbn(Isbn::fromString('9780306406157'));
        $book->changeCover(CoverUrl::fromString('https://covers.openlibrary.org/b/id/1-L.jpg'));
        $book->setDepth(Depth::ReadAnalytically);
        $repository->save($book);

        $found = $repository->find($id);

        $this->assertNotNull($found);
        $this->assertSame('9780306406157', $found->isbn()?->toString());
        $this->assertSame('https://covers.openlibrary.org/b/id/1-L.jpg', $found->coverUrl()?->toString());
        $this->assertSame(Depth::ReadAnalytically, $found->depth());
    }

    public function test_clearing_the_isbn_and_cover_survives_a_save(): void
    {
        $repository = $this->makeRepository();
        $id = BookId::fromString('00000000-0000-7000-8000-0000000000c2');
        $book = Book::add($id, Title::fromString('Dune'), new \DateTimeImmutable('2026-11-07T15:04:05+00:00'));
        $book->assignIsbn(Isbn::fromString('9780306406157'));
        $book->changeCover(CoverUrl::fromString('https://covers.openlibrary.org/b/id/1-L.jpg'));
        $repository->save($book);

        $book->assignIsbn(null);
        $book->changeCover(null);
        $repository->save($book);

        $found = $repository->find($id);
        $this->assertNotNull($found);
        $this->assertNull($found->isbn());
        $this->assertNull($found->coverUrl());
    }

    public function test_a_summary_survives_a_save(): void
    {
        $repository = $this->makeRepository();
        $id = BookId::fromString('00000000-0000-7000-8000-0000000000c8');
        $book = Book::add($id, Title::fromString('Dune'), new \DateTimeImmutable('2026-11-07T15:04:05+00:00'));
        $book->summarize(Summary::fromString("A desert planet.\nA young heir."));
        $repository->save($book);

        $this->assertSame("A desert planet.\nA young heir.", $repository->find($id)?->summary()?->toString());
    }

    public function test_clearing_a_summary_survives_a_save(): void
    {
        $repository = $this->makeRepository();
        $id = BookId::fromString('00000000-0000-7000-8000-0000000000c9');
        $book = Book::add($id, Title::fromString('Dune'), new \DateTimeImmutable('2026-11-07T15:04:05+00:00'));
        $book->summarize(Summary::fromString('A desert planet.'));
        $repository->save($book);

        $book->summarize(null);
        $repository->save($book);

        $found = $repository->find($id);
        $this->assertNotNull($found);
        $this->assertNull($found->summary());
    }

    public function test_reading_notes_survive_a_save_and_can_be_cleared(): void
    {
        $repository = $this->makeRepository();
        $id = BookId::fromString('00000000-0000-7000-8000-0000000000ca');
        $book = Book::add($id, Title::fromString('Dune'), new \DateTimeImmutable('2026-11-07T15:04:05+00:00'));
        $book->writeNotes(ReadingNotes::fromString("## Unity\n\n| Term | Meaning |\n| --- | --- |\n| Spice | The melange |"));
        $repository->save($book);

        $this->assertSame("## Unity\n\n| Term | Meaning |\n| --- | --- |\n| Spice | The melange |", $repository->find($id)?->readingNotes()?->toString());

        $book->writeNotes(null);
        $repository->save($book);

        $this->assertNull($repository->find($id)?->readingNotes());
    }

    public function test_inspectional_notes_survive_a_save_and_can_be_cleared(): void
    {
        $repository = $this->makeRepository();
        $id = BookId::fromString('00000000-0000-7000-8000-0000000000cb');
        $book = Book::add($id, Title::fromString('Dune'), new \DateTimeImmutable('2026-11-07T15:04:05+00:00'));
        $book->writeInspectionalNotes(InspectionalNotes::fromString("### The one thing\n\nSee [[Cosmos]]."));
        $repository->save($book);

        $found = $repository->find($id);
        $this->assertSame("### The one thing\n\nSee [[Cosmos]].", $found?->inspectionalNotes()?->toString());
        $this->assertNull($found?->readingNotes());

        $book->writeInspectionalNotes(null);
        $repository->save($book);

        $this->assertNull($repository->find($id)?->inspectionalNotes());
    }

    public function test_a_books_categories_survive_a_save(): void
    {
        $repository = $this->makeRepository();
        $id = BookId::fromString('00000000-0000-7000-8000-0000000000c3');
        $first = CategoryId::fromString('00000000-0000-7000-8000-0000000000d1');
        $second = CategoryId::fromString('00000000-0000-7000-8000-0000000000d2');
        $this->ensureCategoryExists($first);
        $this->ensureCategoryExists($second);
        $book = Book::add($id, Title::fromString('Dune'), new \DateTimeImmutable('2026-11-07T15:04:05+00:00'));
        $book->categorize($second);
        $book->categorize($first);
        $repository->save($book);

        $found = $repository->find($id);

        $this->assertNotNull($found);
        $this->assertSame([$first->toString(), $second->toString()], self::sortedIds($found));
    }

    public function test_taking_a_book_out_of_a_category_survives_a_save(): void
    {
        $repository = $this->makeRepository();
        $id = BookId::fromString('00000000-0000-7000-8000-0000000000c4');
        $first = CategoryId::fromString('00000000-0000-7000-8000-0000000000d1');
        $second = CategoryId::fromString('00000000-0000-7000-8000-0000000000d2');
        $this->ensureCategoryExists($first);
        $this->ensureCategoryExists($second);
        $book = Book::add($id, Title::fromString('Dune'), new \DateTimeImmutable('2026-11-07T15:04:05+00:00'));
        $book->categorize($first);
        $book->categorize($second);
        $repository->save($book);

        $book->uncategorize($first);
        $repository->save($book);

        $found = $repository->find($id);
        $this->assertNotNull($found);
        $this->assertSame([$second->toString()], self::sortedIds($found));
    }

    public function test_all_returns_each_book_with_its_own_categories(): void
    {
        $repository = $this->makeRepository();
        $at = new \DateTimeImmutable('2026-11-07T15:04:05+00:00');
        $first = CategoryId::fromString('00000000-0000-7000-8000-0000000000d1');
        $second = CategoryId::fromString('00000000-0000-7000-8000-0000000000d2');
        $this->ensureCategoryExists($first);
        $this->ensureCategoryExists($second);
        $a = Book::add(BookId::fromString('00000000-0000-7000-8000-0000000000c5'), Title::fromString('A'), $at);
        $a->categorize($first);
        $b = Book::add(BookId::fromString('00000000-0000-7000-8000-0000000000c6'), Title::fromString('B'), $at);
        $b->categorize($second);
        $c = Book::add(BookId::fromString('00000000-0000-7000-8000-0000000000c7'), Title::fromString('C'), $at);
        $repository->save($a);
        $repository->save($b);
        $repository->save($c);

        $byTitle = [];
        foreach ($repository->all() as $book) {
            $byTitle[$book->title()->toString()] = self::sortedIds($book);
        }

        $this->assertSame([$first->toString()], $byTitle['A']);
        $this->assertSame([$second->toString()], $byTitle['B']);
        $this->assertSame([], $byTitle['C']);
    }

    /** @return list<string> */
    private static function sortedIds(Book $book): array
    {
        $ids = array_map(static fn (CategoryId $id): string => $id->toString(), $book->categoryIds());
        sort($ids);

        return $ids;
    }
}
