<?php

declare(strict_types=1);

namespace App\Mcp\Tools;

use App\Mcp\Catalog;
use Bathys\Application\SetEdition;
use Bathys\Domain\Book\BookId;
use Bathys\Domain\Book\Isbn;
use Illuminate\Contracts\JsonSchema\JsonSchema;
use Laravel\Mcp\Request;
use Laravel\Mcp\Response;
use Laravel\Mcp\ResponseFactory;
use Laravel\Mcp\Server\Attributes\Description;
use Laravel\Mcp\Server\Tool;
use Laravel\Mcp\Server\Tools\Annotations\IsIdempotent;

#[Description('Choose which edition a book is: sets its ISBN and replaces its cover with that edition\'s cover from Open Library. Use the current mainstream English edition unless Ryan names another. Refused if another book has that ISBN. If coverReplaced is false, that edition has no cover on Open Library or Open Library could not be reached; the ISBN is still set and the old cover kept.')]
#[IsIdempotent]
class SetEditionTool extends Tool
{
    protected string $name = 'set-edition';

    public function schema(JsonSchema $schema): array
    {
        return [
            'id' => $schema->string()->required()->description('The book id (a UUID).'),
            'isbn' => $schema->string()->required()->description('The ISBN of the edition (10 or 13 digits; hyphens are fine).'),
        ];
    }

    public function handle(Request $request, Catalog $catalog, SetEdition $setEdition): Response|ResponseFactory
    {
        $input = $request->validate([
            'id' => ['required', 'string'],
            'isbn' => ['required', 'string'],
        ]);

        return $catalog->guard(function () use ($input, $catalog, $setEdition) {
            $result = $setEdition->execute(BookId::fromString($input['id']), Isbn::fromString($input['isbn']));

            return Response::structured([
                ...$catalog->document($result->book),
                'meta' => ['coverReplaced' => $result->coverReplaced],
            ]);
        });
    }
}
