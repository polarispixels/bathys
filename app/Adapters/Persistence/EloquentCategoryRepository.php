<?php

declare(strict_types=1);

namespace App\Adapters\Persistence;

use App\Models\CategoryRecord;
use Bathys\Domain\Category\Category;
use Bathys\Domain\Category\CategoryId;
use Bathys\Ports\CategoryRepository;

/**
 * Plugs the CategoryRepository port into Postgres through Eloquent, the same
 * way EloquentBookRepository does for books.
 */
final class EloquentCategoryRepository implements CategoryRepository
{
    public function __construct(private readonly CategoryMapper $mapper) {}

    public function save(Category $category): void
    {
        $id = $category->id()->toString();
        $record = CategoryRecord::query()->find($id) ?? new CategoryRecord(['id' => $id]);

        $this->mapper->fill($record, $category)->save();
    }

    public function find(CategoryId $id): ?Category
    {
        $record = CategoryRecord::query()->find($id->toString());

        return $record === null ? null : $this->mapper->toDomain($record);
    }

    public function remove(CategoryId $id): void
    {
        CategoryRecord::query()->whereKey($id->toString())->delete();
    }

    public function all(): array
    {
        return array_values(
            CategoryRecord::query()
                ->get()
                ->map(fn (CategoryRecord $record): Category => $this->mapper->toDomain($record))
                ->all(),
        );
    }
}
