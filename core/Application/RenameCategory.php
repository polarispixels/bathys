<?php

declare(strict_types=1);

namespace Bathys\Application;

use Bathys\Domain\Category\Category;
use Bathys\Domain\Category\CategoryId;
use Bathys\Domain\Category\CategoryName;
use Bathys\Ports\CategoryRepository;

/** Renames a category. Its own current name does not count as taken, so "fiction" may become "Fiction". */
final class RenameCategory
{
    public function __construct(private CategoryRepository $categories) {}

    public function execute(CategoryId $id, CategoryName $name): Category
    {
        $category = $this->categories->find($id) ?? throw CategoryNotFound::withId($id);

        foreach ($this->categories->all() as $existing) {
            if (! $existing->id()->equals($id) && $existing->isNamed($name)) {
                throw CategoryNameTaken::named($name);
            }
        }

        $category->rename($name);
        $this->categories->save($category);

        return $category;
    }
}
