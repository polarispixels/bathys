<?php

declare(strict_types=1);

namespace Tests\Adapters\Persistence;

use App\Models\BookRecord;
use App\Models\CategoryRecord;
use Bathys\Domain\Book\Book;
use Bathys\Domain\Book\BookId;
use Bathys\Domain\Book\Isbn;
use Bathys\Domain\Book\Title;
use Bathys\Domain\Category\CategoryId;
use Bathys\Ports\BookRepository;
use Illuminate\Database\QueryException;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Tests\Shared\BookRepositoryContract;
use Tests\TestCase;

/**
 * Runs the shared repository suite against real Postgres, so the database
 * adapter must behave exactly like the in-memory double.
 */
final class EloquentBookRepositoryTest extends TestCase
{
    use BookRepositoryContract;
    use RefreshDatabase;

    /**
     * The seed migrations put the first shelf and its categories in the tables,
     * outside the test transaction. These tests need an empty repository, so
     * clear both first.
     */
    protected function setUp(): void
    {
        parent::setUp();

        BookRecord::query()->delete();
        CategoryRecord::query()->delete();
    }

    protected function makeRepository(): BookRepository
    {
        return app(BookRepository::class);
    }

    protected function ensureCategoryExists(CategoryId $id): void
    {
        CategoryRecord::query()->firstOrCreate(['id' => $id->toString()], ['name' => 'Category '.$id->toString()]);
    }

    public function test_the_instant_survives_a_session_time_zone(): void
    {
        DB::statement("SET TIME ZONE 'America/New_York'");
        $repository = $this->makeRepository();
        $at = new \DateTimeImmutable('2026-11-07T15:04:05+00:00');
        $repository->save(Book::add(
            BookId::fromString('00000000-0000-7000-8000-0000000000af'),
            Title::fromString('Dune'),
            $at,
        ));

        $listed = $repository->all();

        $this->assertCount(1, $listed);
        $this->assertSame($at->getTimestamp(), $listed[0]->addedAt()->getTimestamp());
        $this->assertSame('UTC', $listed[0]->addedAt()->getTimezone()->getName());
    }

    public function test_deleting_a_category_removes_its_links_but_not_the_book(): void
    {
        $repository = $this->makeRepository();
        $categoryId = CategoryId::fromString('00000000-0000-7000-8000-0000000000d1');
        $this->ensureCategoryExists($categoryId);
        $book = Book::add(BookId::fromString('00000000-0000-7000-8000-0000000000e1'), Title::fromString('Dune'), new \DateTimeImmutable('2026-11-07T15:04:05+00:00'));
        $book->categorize($categoryId);
        $repository->save($book);

        CategoryRecord::query()->whereKey($categoryId->toString())->delete();

        $this->assertSame(0, DB::table('book_category')->count());
        $this->assertSame([], $repository->find($book->id())?->categoryIds());
    }

    public function test_removing_a_book_removes_its_links(): void
    {
        $repository = $this->makeRepository();
        $categoryId = CategoryId::fromString('00000000-0000-7000-8000-0000000000d1');
        $this->ensureCategoryExists($categoryId);
        $book = Book::add(BookId::fromString('00000000-0000-7000-8000-0000000000e2'), Title::fromString('Dune'), new \DateTimeImmutable('2026-11-07T15:04:05+00:00'));
        $book->categorize($categoryId);
        $repository->save($book);

        $repository->remove($book->id());

        $this->assertSame(0, DB::table('book_category')->count());
        $this->assertSame(1, CategoryRecord::query()->count());
    }

    public function test_the_database_refuses_a_second_book_with_the_same_isbn(): void
    {
        $repository = $this->makeRepository();
        $at = new \DateTimeImmutable('2026-11-07T15:04:05+00:00');
        $first = Book::add(BookId::fromString('00000000-0000-7000-8000-0000000000e3'), Title::fromString('Dune'), $at);
        $first->assignIsbn(Isbn::fromString('9780306406157'));
        $second = Book::add(BookId::fromString('00000000-0000-7000-8000-0000000000e4'), Title::fromString('Dune again'), $at);
        $second->assignIsbn(Isbn::fromString('9780306406157'));
        $repository->save($first);

        $this->expectException(UniqueConstraintViolationException::class);

        $repository->save($second);
    }

    public function test_listing_does_not_query_per_book(): void
    {
        $repository = $this->makeRepository();
        $categoryId = CategoryId::fromString('00000000-0000-7000-8000-0000000000d1');
        $this->ensureCategoryExists($categoryId);
        for ($n = 1; $n <= 20; $n++) {
            $book = Book::add(
                BookId::fromString(sprintf('00000000-0000-7000-8000-%012x', 0xF00 + $n)),
                Title::fromString('Book '.$n),
                new \DateTimeImmutable('2026-11-07T15:04:05+00:00'),
            );
            $book->categorize($categoryId);
            $repository->save($book);
        }

        DB::flushQueryLog();
        DB::enableQueryLog();
        $listed = $repository->all();
        $queries = DB::getQueryLog();
        DB::disableQueryLog();

        $this->assertCount(20, $listed);
        $this->assertLessThanOrEqual(2, count($queries));
    }

    public function test_the_database_refuses_a_depth_outside_0_to_5(): void
    {
        $repository = $this->makeRepository();
        $id = BookId::fromString('00000000-0000-7000-8000-0000000000e6');
        $repository->save(Book::add($id, Title::fromString('Dune'), new \DateTimeImmutable('2026-11-07T15:04:05+00:00')));

        $this->expectException(QueryException::class);

        DB::table('books')->where('id', $id->toString())->update(['depth' => 9]);
    }

    public function test_finding_a_book_loads_its_categories_in_the_same_two_queries(): void
    {
        $repository = $this->makeRepository();
        $categoryId = CategoryId::fromString('00000000-0000-7000-8000-0000000000d2');
        $this->ensureCategoryExists($categoryId);
        $id = BookId::fromString('00000000-0000-7000-8000-0000000000e7');
        $book = Book::add($id, Title::fromString('Dune'), new \DateTimeImmutable('2026-11-07T15:04:05+00:00'));
        $book->categorize($categoryId);
        $repository->save($book);

        DB::flushQueryLog();
        DB::enableQueryLog();
        $repository->find($id);
        $log = DB::getQueryLog();
        DB::disableQueryLog();

        $this->assertLessThanOrEqual(2, count($log));
        // With one book, a lazy load also costs two queries. An eager load
        // fetches the links with "book_id" in (...); a lazy one with "book_id" = ?.
        $this->assertStringContainsString('"book_id" in (', implode(' ', array_column($log, 'query')));
    }

    public function test_a_failed_save_changes_nothing(): void
    {
        $repository = $this->makeRepository();
        $id = BookId::fromString('00000000-0000-7000-8000-0000000000e5');
        $book = Book::add($id, Title::fromString('Before'), new \DateTimeImmutable('2026-11-07T15:04:05+00:00'));
        $repository->save($book);

        $book->retitle(Title::fromString('After'));
        $book->categorize(CategoryId::fromString('00000000-0000-7000-8000-0000000000d9'));

        // The repository's transaction is a savepoint inside the test's own
        // transaction. Without it, the foreign-key error would poison the outer
        // transaction and this test would error with "current transaction is
        // aborted" instead of failing the assertion.
        try {
            $repository->save($book);
            $this->fail('Saving a link to a category that is not stored should fail.');
        } catch (QueryException) {
            // Expected: the foreign key refuses the link.
        }

        $this->assertSame('Before', $repository->find($id)?->title()->toString());
    }
}
