<?php

declare(strict_types=1);

namespace App\Http\Controllers\Web;

use App\Http\Resources\BookResource;
use App\Http\Resources\CategoryResource;
use App\Http\Resources\DepthLevelResource;
use App\Http\Web\BookTitles;
use App\Http\Web\ReadingNotesRenderer;
use Bathys\Application\BookNotFound;
use Bathys\Application\ListBooks;
use Bathys\Application\ListCategories;
use Bathys\Application\ShowBook;
use Bathys\Domain\Book\BookId;
use Bathys\Domain\Book\Depth;
use Bathys\Domain\Book\Status;
use Bathys\Domain\Category\Category;
use Bathys\Domain\Category\CategoryId;
use Inertia\Inertia;
use Inertia\Response;
use Symfony\Component\HttpKernel\Exception\NotFoundHttpException;

/**
 * One book's page. The four data props go through the same resources the API
 * uses (ADR-0008), so the contract covers what this page receives. The last
 * two, inspectionalNotesHtml and readingNotesHtml, are not new data: they are
 * the contract's inspectionalNotes and readingNotes turned into safe HTML here,
 * so the browser never parses Markdown or trusts raw HTML. Books named as
 * [[Title]] in either one are looked up in the catalog (shelf and wishlist),
 * and only when the book has notes.
 */
final class BookPageController
{
    public function __invoke(string $id, ShowBook $showBook, ListCategories $listCategories, ListBooks $listBooks, ReadingNotesRenderer $notes): Response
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

        $titles = $book->inspectionalNotes() === null && $book->readingNotes() === null
            ? new BookTitles
            : new BookTitles([...$listBooks->execute(Status::OnShelf), ...$listBooks->execute(Status::Wanted)]);

        return Inertia::render('book', [
            'book' => ['data' => (new BookResource($book))->resolve()],
            'categories' => ['data' => CategoryResource::collection($categories)->resolve()],
            'depthLevel' => ['data' => (new DepthLevelResource($book->depth()))->resolve()],
            // All six, so the picker shows every level; the same data the API's depth-levels endpoint serves.
            'depthLevels' => ['data' => DepthLevelResource::collection(Depth::cases())->resolve()],
            'inspectionalNotesHtml' => $book->inspectionalNotes() === null ? null : $notes->render($book->inspectionalNotes(), $titles),
            'readingNotesHtml' => $book->readingNotes() === null ? null : $notes->render($book->readingNotes(), $titles),
        ]);
    }
}
