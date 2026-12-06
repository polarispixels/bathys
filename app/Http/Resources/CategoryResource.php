<?php

declare(strict_types=1);

namespace App\Http\Resources;

use Bathys\Domain\Category\Category;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/**
 * A category in the shape of the contract's CategoryResource.
 *
 * @property Category $resource
 */
final class CategoryResource extends JsonResource
{
    /**
     * @return array{type: string, id: string, attributes: array{name: string}}
     */
    public function toArray(Request $request): array
    {
        return [
            'type' => 'categories',
            'id' => $this->resource->id()->toString(),
            'attributes' => ['name' => $this->resource->name()->toString()],
        ];
    }
}
