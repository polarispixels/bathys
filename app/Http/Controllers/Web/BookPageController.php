<?php

declare(strict_types=1);

namespace App\Http\Controllers\Web;

use App\Http\Resources\BookResource;
use App\Http\Resources\CategoryResource;
use App\Http\Resources\DepthLevelResource;
use App\Http\Web\ReadingNotesRenderer;
use Bathys\Application\BookNotFound;
use Bathys\Application\ListCategories;
use Bathys\Application\ShowBook;
use Bathys\Domain\Book\BookId;
use Bathys\Domain\Book\Depth;
use Bathys\Domain\Category\Category;
use Bathys\Domain\Category\CategoryId;
use Inertia\Inertia;
use Inertia\Response;
use Symfony\Component\HttpKernel\Exception\NotFoundHttpException;

/**
 * One book's page. The four data props go through the same resources the API
 * uses (ADR-0008), so the contract covers what this page receives. The fifth,
 * readingNotesHtml, is not new data: it is the contract's readingNotes turned
 * into safe HTML here, so the browser never parses Markdown or trusts raw HTML.
 */
final class BookPageController
{
    public function __invoke(string $id, ShowBook $showBook, ListCategories $listCategories, ReadingNotesRenderer $notes): Response
    {
        try {
            $book = $showBook->execute(BookId::fromString($id));
        } catch (BookNotFound) {
            throw new NotFoundHttpException;
        }

        $held = array_map(fn (CategoryId $categoryId): string => $categoryId->toString(), $book->categoryIds());

        // ListCategories already sorts by name, and the filter keeps that order.
        $categories = array_values(array_filter(
            $listCategories->execute(),
            fn (Category $category): bool => in_array($category->id()->toString(), $held, true),
        ));

        return Inertia::render('book', [
            'book' => ['data' => (new BookResource($book))->resolve()],
            'categories' => ['data' => CategoryResource::collection($categories)->resolve()],
            'depthLevel' => ['data' => (new DepthLevelResource($book->depth()))->resolve()],
            // All six, so the picker shows every level; the same data the API's depth-levels endpoint serves.
            'depthLevels' => ['data' => DepthLevelResource::collection(Depth::cases())->resolve()],
            'readingNotesHtml' => $book->readingNotes() === null ? null : $notes->render($book->readingNotes()),
        ]);
    }
}
