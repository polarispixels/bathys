<?php

declare(strict_types=1);

namespace App\Mcp;

use App\Http\Resources\BookResource;
use App\Http\Resources\CategoryResource;
use Bathys\Application\BookAlreadyInCatalog;
use Bathys\Application\BookNotFound;
use Bathys\Application\CategoryNotFound;
use Bathys\Application\ListBooks;
use Bathys\Application\ListCategories;
use Bathys\Domain\Book\Book;
use Bathys\Domain\Book\Status;
use Bathys\Domain\Category\Category;
use Bathys\Domain\Category\CategoryId;
use Bathys\Domain\InvalidValue;
use Bathys\Domain\Text;
use Laravel\Mcp\Response;
use Laravel\Mcp\ResponseFactory;

/**
 * What the six tools share: category names to ids, books to JSON:API
 * documents, and core refusals to tool errors. Tools stay thin; this class
 * holds no rules of its own, only translation.
 */
final class Catalog
{
    public function __construct(
        private ListCategories $listCategories,
        private ListBooks $listBooks,
    ) {}

    /**
     * Turn category names (any case, any spacing) into ids. Checks every name
     * before returning, so a caller can validate before it changes anything.
     *
     * @param  list<string>  $names
     * @return list<CategoryId>
     *
     * @throws UnknownCategoryName
     */
    public function categoryIds(array $names): array
    {
        $categories = $this->listCategories->execute();
        $ids = [];

        foreach ($names as $name) {
            $match = $this->matching($categories, $name)
                ?? throw UnknownCategoryName::named($name, array_map(fn (Category $c): string => $c->name()->toString(), $categories));
            $ids[$match->id()->toString()] = $match->id();
        }

        return array_values($ids);
    }

    /**
     * @param  Book|list<Book>  $books
     * @return array{data: array<mixed>, included: list<array<mixed>>}
     */
    public function document(Book|array $books, bool $withNotes = true): array
    {
        $list = $books instanceof Book ? [$books] : $books;
        $wanted = [];

        foreach ($list as $book) {
            foreach ($book->categoryIds() as $id) {
                $wanted[$id->toString()] = true;
            }
        }

        $included = array_map(
            fn (Category $category): array => (new CategoryResource($category))->resolve(),
            array_values(array_filter($this->listCategories->execute(), fn (Category $c): bool => isset($wanted[$c->id()->toString()]))),
        );

        return [
            'data' => $books instanceof Book
                ? $this->resolved($books, $withNotes)
                : array_map(fn (Book $book): array => $this->resolved($book, $withNotes), $list),
            'included' => $included,
        ];
    }

    /**
     * @return array<mixed>
     */
    private function resolved(Book $book, bool $withNotes): array
    {
        $resolved = (new BookResource($book))->resolve();

        if (! $withNotes) {
            unset($resolved['attributes']['readingNotes'], $resolved['attributes']['inspectionalNotes']);
        }

        return $resolved;
    }

    /**
     * Every category with how many books (shelf and wanted) are in it.
     *
     * @return array{data: list<array<mixed>>}
     */
    public function categoryDocument(): array
    {
        $counts = [];
        foreach ([Status::OnShelf, Status::Wanted] as $status) {
            foreach ($this->listBooks->execute($status) as $book) {
                foreach ($book->categoryIds() as $id) {
                    $counts[$id->toString()] = ($counts[$id->toString()] ?? 0) + 1;
                }
            }
        }

        return ['data' => array_map(
            fn (Category $category): array => [
                ...(new CategoryResource($category))->resolve(),
                'meta' => ['bookCount' => $counts[$category->id()->toString()] ?? 0],
            ],
            $this->listCategories->execute(),
        )];
    }

    /**
     * Run a tool body. A refusal from the core becomes a tool error that the
     * model can read and act on; nothing else is caught.
     *
     * @param  callable(): (Response|ResponseFactory)  $body
     */
    public function guard(callable $body): Response|ResponseFactory
    {
        try {
            return $body();
        } catch (BookAlreadyInCatalog $e) {
            return Response::error($e->getMessage().' Its id is '.$e->existing()->id()->toString().'.');
        } catch (InvalidValue|BookNotFound|CategoryNotFound|UnknownCategoryName $e) {
            return Response::error($e->getMessage());
        }
    }

    /** @param list<Category> $categories */
    private function matching(array $categories, string $name): ?Category
    {
        $wanted = self::comparable($name);

        foreach ($categories as $category) {
            if (self::comparable($category->name()->toString()) === $wanted) {
                return $category;
            }
        }

        return null;
    }

    private static function comparable(string $name): string
    {
        return mb_strtolower(Text::normalize($name));
    }
}
