<?php

declare(strict_types=1);

namespace App\Http\Controllers\Api;

use App\Http\Api\JsonApiResponse;
use App\Http\Api\ReadsBookFilter;
use App\Http\Resources\BookResource;
use Bathys\Application\ListBooks;
use Bathys\Application\ShowBook;
use Bathys\Domain\Book\BookId;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Response;

/**
 * The books under /api. Each method reads the request, calls one use case, and
 * returns a resource; failures are thrown and rendered by ApiErrorRenderer.
 */
final class BookController
{
    public function index(Request $request, ReadsBookFilter $reader, ListBooks $listBooks): JsonResponse
    {
        $read = $reader->read($request);

        return JsonApiResponse::data([
            'data' => BookResource::collection($listBooks->execute($read['status'], $read['filter']))->resolve(),
        ]);
    }

    public function show(string $id, ShowBook $showBook): JsonResponse
    {
        return JsonApiResponse::data([
            'data' => (new BookResource($showBook->execute(BookId::fromString($id))))->resolve(),
        ]);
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
