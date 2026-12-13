<?php

declare(strict_types=1);

namespace App\Mcp\Tools;

use App\Mcp\Catalog;
use Bathys\Application\BookFilter;
use Bathys\Application\ListBooks;
use Bathys\Domain\Book\Depth;
use Bathys\Domain\Book\Status;
use Illuminate\Contracts\JsonSchema\JsonSchema;
use Laravel\Mcp\Request;
use Laravel\Mcp\Response;
use Laravel\Mcp\ResponseFactory;
use Laravel\Mcp\Server\Attributes\Description;
use Laravel\Mcp\Server\Tool;
use Laravel\Mcp\Server\Tools\Annotations\IsReadOnly;

#[Description('Search the catalog. Every filter is optional. Returns books as a JSON:API document, with their categories under "included". Notes are left out of the results; use get-book for the notes of one book. Status "any" (the default) lists shelf books, then wanted books.')]
#[IsReadOnly]
class SearchBooksTool extends Tool
{
    protected string $name = 'search-books';

    public function schema(JsonSchema $schema): array
    {
        return [
            'status' => $schema->string()->enum(['shelf', 'wanted', 'any'])->description('"shelf" is owned, "wanted" is the wishlist. Default "any".'),
            'text' => $schema->string()->description('Matches part of a title or an author, ignoring case.'),
            'category' => $schema->string()->description('A category name, as listed by list-categories. Case and spacing do not matter.'),
            'depth' => $schema->integer()->min(0)->max(5)->description('Only books at exactly this reading depth, 0 to 5.'),
        ];
    }

    public function handle(Request $request, Catalog $catalog, ListBooks $listBooks): Response|ResponseFactory
    {
        $input = $request->validate([
            'status' => ['nullable', 'in:shelf,wanted,any'],
            'text' => ['nullable', 'string', 'max:200'],
            'category' => ['nullable', 'string', 'max:200'],
            'depth' => ['nullable', 'integer', 'between:0,5'],
        ]);

        return $catalog->guard(function () use ($input, $catalog, $listBooks) {
            $category = isset($input['category']) ? $catalog->categoryIds([$input['category']])[0] : null;
            $depth = isset($input['depth']) ? Depth::from((int) $input['depth']) : null;
            $filter = new BookFilter($category, $depth, null, $input['text'] ?? null);

            $statuses = match ($input['status'] ?? 'any') {
                'shelf' => [Status::OnShelf],
                'wanted' => [Status::Wanted],
                default => [Status::OnShelf, Status::Wanted],
            };
            $books = [];
            foreach ($statuses as $status) {
                array_push($books, ...$listBooks->execute($status, $filter));
            }

            return Response::structured($catalog->document($books, withNotes: false));
        });
    }
}
