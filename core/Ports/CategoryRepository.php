<?php

declare(strict_types=1);

namespace Bathys\Ports;

use Bathys\Domain\Category\Category;
use Bathys\Domain\Category\CategoryId;

/**
 * A port for keeping categories, shaped like BookRepository: the core says
 * what it needs (save, find, remove, list) and never how. Whether two
 * categories may share a name is a use case rule, not a storage rule.
 */
interface CategoryRepository
{
    /** Stores the category. One with the same id already stored is replaced. */
    public function save(Category $category): void;

    /** The category with this id, or null when there is none. */
    public function find(CategoryId $id): ?Category;

    /** Deletes the category. Removing an id that is not stored does nothing. */
    public function remove(CategoryId $id): void;

    /**
     * Every category. The order is not specified.
     *
     * @return list<Category>
     */
    public function all(): array;
}
