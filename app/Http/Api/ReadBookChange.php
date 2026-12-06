<?php

declare(strict_types=1);

namespace App\Http\Api;

use Bathys\Application\BookChanges;
use Bathys\Application\CategoryNotFound;
use Bathys\Domain\Category\CategoryId;

/**
 * What ReadsBookChange found in a PATCH body: the changes to apply, and the
 * category ids in the order the client sent them. The order is kept for one
 * purpose: if a category turns out not to exist, the error can point at its
 * place in the list (`/data/relationships/categories/data/N`).
 */
final readonly class ReadBookChange
{
    /** @param  list<CategoryId>  $sentCategoryIds */
    public function __construct(
        public BookChanges $changes,
        private array $sentCategoryIds,
    ) {}

    /** The 404 for a category the use case could not find, pointing at where the client sent it. */
    public function categoryNotFound(CategoryNotFound $e): InvalidDocument
    {
        $missing = $e->categoryId()->toString();

        foreach ($this->sentCategoryIds as $index => $sent) {
            if ($sent->toString() === $missing) {
                return new InvalidDocument([
                    new ApiError(404, 'not_found', 'Not found', $e->getMessage(), pointer: "/data/relationships/categories/data/{$index}"),
                ], 404);
            }
        }

        // Not one the body named, so there is nothing to point at.
        return new InvalidDocument([new ApiError(404, 'not_found', 'Not found', $e->getMessage())], 404);
    }
}
