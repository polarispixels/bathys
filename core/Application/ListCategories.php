<?php

declare(strict_types=1);

namespace Bathys\Application;

use Bathys\Domain\Category\Category;
use Bathys\Ports\CategoryRepository;

/** Lists every category by name, ignoring case, then by id so the order never wobbles. */
final class ListCategories
{
    public function __construct(private CategoryRepository $categories) {}

    /**
     * @return list<Category>
     */
    public function execute(): array
    {
        $all = $this->categories->all();

        usort($all, static fn (Category $a, Category $b): int => [mb_strtolower($a->name()->toString()), $a->id()->toString()]
            <=> [mb_strtolower($b->name()->toString()), $b->id()->toString()]);

        return $all;
    }
}
