<?php

declare(strict_types=1);

namespace App\Http\Controllers\Api;

use App\Http\Api\JsonApiResponse;
use App\Http\Api\ReadsCategory;
use App\Http\Resources\CategoryResource;
use Bathys\Application\AddCategory;
use Bathys\Application\ListCategories;
use Bathys\Application\RemoveCategory;
use Bathys\Application\RenameCategory;
use Bathys\Domain\Category\CategoryId;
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

    public function store(Request $request, ReadsCategory $reader, AddCategory $addCategory): JsonResponse
    {
        $category = $addCategory->execute($reader->readNew($request));

        return JsonApiResponse::data(['data' => (new CategoryResource($category))->resolve()], 201);
    }

    public function update(Request $request, string $id, ReadsCategory $reader, RenameCategory $renameCategory): JsonResponse
    {
        $category = $renameCategory->execute(CategoryId::fromString($id), $reader->readChange($request, $id));

        return JsonApiResponse::data(['data' => (new CategoryResource($category))->resolve()]);
    }

    public function destroy(string $id, RemoveCategory $removeCategory): Response
    {
        $removeCategory->execute(CategoryId::fromString($id));

        return JsonApiResponse::noContent();
    }
}
