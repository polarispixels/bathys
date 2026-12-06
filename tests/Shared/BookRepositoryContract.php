<?php

declare(strict_types=1);

namespace Tests\Shared;

use Bathys\Domain\Book\Author;
use Bathys\Domain\Book\Book;
use Bathys\Domain\Book\BookId;
use Bathys\Domain\Book\Status;
use Bathys\Domain\Book\Title;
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
}
