<?php

declare(strict_types=1);

namespace App\Http\Controllers\Api;

use App\Http\Api\JsonApiResponse;
use App\Http\Resources\DepthLevelResource;
use Bathys\Domain\Book\Depth;
use Illuminate\Http\JsonResponse;

/** The six depth levels. No use case: the Depth enum is the source, and reading it is allowed. */
final class DepthLevelController
{
    public function __invoke(): JsonResponse
    {
        return JsonApiResponse::data(['data' => DepthLevelResource::collection(Depth::cases())->resolve()]);
    }
}
