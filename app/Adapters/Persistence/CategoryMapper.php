<?php

declare(strict_types=1);

namespace App\Adapters\Persistence;

use App\Models\CategoryRecord;
use Bathys\Domain\Category\Category;
use Bathys\Domain\Category\CategoryId;
use Bathys\Domain\Category\CategoryName;

/**
 * Translates between the domain's Category and the database's CategoryRecord,
 * the same job BookMapper does for books.
 */
final class CategoryMapper
{
    public function toDomain(CategoryRecord $record): Category
    {
        return new Category(
            CategoryId::fromString($record->id),
            CategoryName::fromString($record->name),
        );
    }

    public function fill(CategoryRecord $record, Category $category): CategoryRecord
    {
        $record->fill(['name' => $category->name()->toString()]);

        return $record;
    }
}
