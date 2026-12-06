<?php

declare(strict_types=1);

namespace App\Http\Controllers\Api;

use App\Http\Api\JsonApiResponse;
use App\Http\Api\ReadsBookChange;
use App\Http\Api\ReadsBookFilter;
use App\Http\Api\ReadsNewBook;
use App\Http\Resources\BookResource;
use Bathys\Application\AddBook;
use Bathys\Application\ChangeBook;
use Bathys\Application\ListBooks;
use Bathys\Application\RemoveBook;
use Bathys\Application\ShowBook;
use Bathys\Domain\Book\BookId;
use Bathys\Domain\Category\CategoryId;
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

    public function store(Request $request, ReadsNewBook $reader, AddBook $addBook): JsonResponse
    {
        $new = $reader->read($request);
        $added = $addBook->execute($new['title'], $new['authors'], $new['status'], $new['isbn'], $new['coverUrl']);
        $document = ['data' => (new BookResource($added->book()))->resolve()];

        // A wanted book that moved to the shelf is not a new resource: 200, and no Location.
        if ($added->wasMovedFromWishlist()) {
            return JsonApiResponse::data($document);
        }

        return JsonApiResponse::data($document, 201, [
            'Location' => route('api.books.show', ['id' => $added->book()->id()->toString()], absolute: false),
        ]);
    }

    public function update(Request $request, string $id, ReadsBookChange $reader, ChangeBook $changeBook): JsonResponse
    {
        $read = $reader->read($request, $id);

        // If a category turns out not to exist, the renderer needs to know where in the list it was sent.
        $request->attributes->set(
            ReadsBookChange::SENT_CATEGORIES,
            array_map(static fn (CategoryId $categoryId): string => $categoryId->toString(), $read['categoryIds']),
        );

        // The id comes from the address. The body's id was only checked against it.
        $book = $changeBook->execute(BookId::fromString($id), $read['changes']);

        return JsonApiResponse::data(['data' => (new BookResource($book))->resolve()]);
    }

    public function destroy(string $id, RemoveBook $removeBook): Response
    {
        $removeBook->execute(BookId::fromString($id));

        return JsonApiResponse::noContent();
    }
}
