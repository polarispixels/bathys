<?php

declare(strict_types=1);

namespace App\Mcp\Tools;

use App\Mcp\Catalog;
use Bathys\Application\ShowBook;
use Bathys\Domain\Book\BookId;
use Illuminate\Contracts\JsonSchema\JsonSchema;
use Laravel\Mcp\Request;
use Laravel\Mcp\Response;
use Laravel\Mcp\ResponseFactory;
use Laravel\Mcp\Server\Attributes\Description;
use Laravel\Mcp\Server\Tool;
use Laravel\Mcp\Server\Tools\Annotations\IsReadOnly;

#[Description('Show one book by its id, with its categories under "included".')]
#[IsReadOnly]
class GetBookTool extends Tool
{
    protected string $name = 'get-book';

    public function schema(JsonSchema $schema): array
    {
        return [
            'id' => $schema->string()->required()->description('The book id (a UUID), as returned by search-books.'),
        ];
    }

    public function handle(Request $request, Catalog $catalog, ShowBook $showBook): Response|ResponseFactory
    {
        $input = $request->validate(['id' => ['required', 'string']]);

        return $catalog->guard(fn () => Response::structured(
            $catalog->document($showBook->execute(BookId::fromString($input['id']))),
        ));
    }
}
