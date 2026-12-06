<?php

declare(strict_types=1);

namespace App\Http\Controllers\Api;

use App\Http\Api\JsonApiResponse;
use App\Http\Resources\CategoryResource;
use Bathys\Application\ListCategories;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Response;

/** The categories under /api. */
final class CategoryController
{
    public function index(ListCategories $listCategories): JsonResponse
    {
        return JsonApiResponse::data(['data' => CategoryResource::collection($listCategories->execute())->resolve()]);
    }

    public function store(Request $request): JsonResponse
    {
        throw new \LogicException('Built in Task 3');
    }

    public function update(Request $request, string $id): JsonResponse
    {
        throw new \LogicException('Built in Task 3');
    }

    public function destroy(string $id): Response
    {
        throw new \LogicException('Built in Task 3');
    }
}
