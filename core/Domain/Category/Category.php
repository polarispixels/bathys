<?php

declare(strict_types=1);

namespace Bathys\Domain\Category;

/**
 * A category: a named group that books can belong to. Like a book it is
 * identified by its id, not its fields, so renaming it leaves it the same
 * category. Whether two categories may share a name needs the whole list, so
 * that rule belongs to the use case that adds or renames one, not here.
 */
final class Category
{
    public function __construct(
        private readonly CategoryId $id,
        private CategoryName $name,
    ) {}

    public function rename(CategoryName $name): void
    {
        $this->name = $name;
    }

    public function id(): CategoryId
    {
        return $this->id;
    }

    public function name(): CategoryName
    {
        return $this->name;
    }

    /** True when the name matches, ignoring case. */
    public function isNamed(CategoryName $name): bool
    {
        return $this->name->equals($name);
    }
}
