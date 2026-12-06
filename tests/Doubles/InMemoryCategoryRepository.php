<?php

declare(strict_types=1);

namespace Tests\Doubles;

use Bathys\Domain\Category\Category;
use Bathys\Domain\Category\CategoryId;
use Bathys\Ports\CategoryRepository;

/**
 * A fake (one kind of test double) that keeps categories in an array. Like
 * InMemoryBookRepository it stores a copy on save and returns copies on read,
 * because a real database hands back a fresh object each time. A use case
 * that renames a loaded category and forgets to save must fail its test. A
 * shallow clone is a true copy here: a category holds only immutable values.
 */
final class InMemoryCategoryRepository implements CategoryRepository
{
    /** @var array<string, Category> */
    private array $categories = [];

    public function save(Category $category): void
    {
        $this->categories[$category->id()->toString()] = clone $category;
    }

    public function find(CategoryId $id): ?Category
    {
        $category = $this->categories[$id->toString()] ?? null;

        return $category === null ? null : clone $category;
    }

    public function remove(CategoryId $id): void
    {
        unset($this->categories[$id->toString()]);
    }

    public function all(): array
    {
        return array_values(array_map(static fn (Category $category): Category => clone $category, $this->categories));
    }
}
