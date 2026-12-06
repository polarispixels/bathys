<?php

declare(strict_types=1);

namespace Bathys\Application;

use Bathys\Domain\Category\Category;
use Bathys\Domain\Category\CategoryName;
use Bathys\Ports\CategoryRepository;
use Bathys\Ports\IdGenerator;

/** Adds a category. Names are unique ignoring case, a rule that needs the whole list, so it lives here and not in Category. */
final class AddCategory
{
    public function __construct(
        private CategoryRepository $categories,
        private IdGenerator $ids,
    ) {}

    public function execute(CategoryName $name): Category
    {
        foreach ($this->categories->all() as $existing) {
            if ($existing->isNamed($name)) {
                throw CategoryNameTaken::named($name);
            }
        }

        $category = new Category($this->ids->nextCategoryId(), $name);
        $this->categories->save($category);

        return $category;
    }
}
