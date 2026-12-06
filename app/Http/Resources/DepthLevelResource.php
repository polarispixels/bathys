<?php

declare(strict_types=1);

namespace App\Http\Resources;

use Bathys\Domain\Book\Depth;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/**
 * One depth level, read from the Depth enum so every client shows the same words.
 *
 * @property Depth $resource
 */
final class DepthLevelResource extends JsonResource
{
    /**
     * @return array{type: string, id: string, attributes: array{value: int, label: string, description: string}}
     */
    public function toArray(Request $request): array
    {
        return [
            'type' => 'depth-levels',
            'id' => (string) $this->resource->value,
            'attributes' => [
                'value' => $this->resource->value,
                'label' => $this->resource->label(),
                'description' => $this->resource->description(),
            ],
        ];
    }
}
