<?php

declare(strict_types=1);

namespace App\Http\Controllers\Web;

use App\Http\Resources\BookResource;
use App\Http\Resources\CategoryResource;
use App\Http\Resources\DepthLevelResource;
use Bathys\Application\ListBooks;
use Bathys\Application\ListCategories;
use Bathys\Domain\Book\Depth;
use Bathys\Domain\Book\Status;
use Inertia\Inertia;
use Inertia\Response;

/**
 * A driving adapter: it calls a use case and hands the result to the resource.
 * It never sees a repository or a model, and an architecture test enforces that.
 */
final class ShelfController
{
    public function __invoke(ListBooks $listBooks, ListCategories $listCategories): Response
    {
        return Inertia::render('shelf', [
            'books' => ['data' => BookResource::collection($listBooks->execute(Status::OnShelf))->resolve()],
            // Every category, in name order. The page filters in the browser from these and each book's links.
            'categories' => ['data' => CategoryResource::collection($listCategories->execute())->resolve()],
            // Each row names its book's depth from these, so the words come from the server.
            'depthLevels' => ['data' => DepthLevelResource::collection(Depth::cases())->resolve()],
        ]);
    }
}
