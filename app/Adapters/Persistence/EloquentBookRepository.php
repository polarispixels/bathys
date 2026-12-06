<?php

declare(strict_types=1);

namespace App\Adapters\Persistence;

use App\Models\BookRecord;
use Bathys\Domain\Book\Book;
use Bathys\Domain\Book\BookId;
use Bathys\Domain\Category\CategoryId;
use Bathys\Ports\BookRepository;
use Illuminate\Support\Facades\DB;

/**
 * An adapter: the piece that plugs a port (BookRepository, defined by the
 * core) into a real technology (Postgres through Eloquent). The core never
 * sees this class, only the interface it implements.
 */
final class EloquentBookRepository implements BookRepository
{
    public function __construct(private readonly BookMapper $mapper) {}

    public function save(Book $book): void
    {
        $id = $book->id()->toString();
        $categoryIds = array_map(static fn (CategoryId $c): string => $c->toString(), $book->categoryIds());

        // The row and its category links are written together or not at all.
        // sync() (not attach) also deletes links the book no longer has.
        DB::transaction(function () use ($book, $id, $categoryIds): void {
            $record = BookRecord::query()->find($id) ?? new BookRecord(['id' => $id]);

            $this->mapper->fill($record, $book)->save();
            $record->categories()->sync($categoryIds);
        });
    }

    public function find(BookId $id): ?Book
    {
        $record = BookRecord::query()->with('categories')->find($id->toString());

        return $record === null ? null : $this->mapper->toDomain($record);
    }

    public function remove(BookId $id): void
    {
        BookRecord::query()->whereKey($id->toString())->delete();
    }

    public function all(): array
    {
        return array_values(
            BookRecord::query()
                ->with('categories')
                ->get()
                ->map(fn (BookRecord $record): Book => $this->mapper->toDomain($record))
                ->all(),
        );
    }
}
