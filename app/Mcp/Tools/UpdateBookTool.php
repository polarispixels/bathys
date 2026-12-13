<?php

declare(strict_types=1);

namespace App\Mcp\Tools;

use App\Mcp\Catalog;
use Bathys\Application\BookChanges;
use Bathys\Application\ChangeBook;
use Bathys\Domain\Book\Author;
use Bathys\Domain\Book\BookId;
use Bathys\Domain\Book\Depth;
use Bathys\Domain\Book\InspectionalNotes;
use Bathys\Domain\Book\Isbn;
use Bathys\Domain\Book\ReadingNotes;
use Bathys\Domain\Book\Status;
use Bathys\Domain\Book\Summary;
use Bathys\Domain\Book\Title;
use Illuminate\Contracts\JsonSchema\JsonSchema;
use Laravel\Mcp\Request;
use Laravel\Mcp\Response;
use Laravel\Mcp\ResponseFactory;
use Laravel\Mcp\Server\Attributes\Description;
use Laravel\Mcp\Server\Tool;
use Laravel\Mcp\Server\Tools\Annotations\IsIdempotent;

#[Description('Change a book. Send only the fields to change; at least one is required. An empty or null isbn, summary, readingNotes, or inspectionalNotes clears it. "categories" replaces the whole set (an empty list clears it): to add one category, read the book with get-book first and send its current categories plus the new one. Books cannot be removed here.')]
#[IsIdempotent]
class UpdateBookTool extends Tool
{
    protected string $name = 'update-book';

    public function schema(JsonSchema $schema): array
    {
        return [
            'id' => $schema->string()->required()->description('The book id (a UUID).'),
            'title' => $schema->string()->description('A new title.'),
            'authors' => $schema->array()->items($schema->string())->description('Replaces the authors.'),
            'isbn' => $schema->string()->nullable()->description('A new ISBN; empty or null clears it.'),
            'summary' => $schema->string()->nullable()->description('A new summary; empty or null clears it.'),
            'inspectionalNotes' => $schema->string()->nullable()->description('Inspectional notes in Markdown (up to 10,000 characters): what an inspectional read tells you. Drafted automatically for every book; send this to rewrite them. Name another book as [[Exact Title]]. Empty or null clears them. Replaces the whole text: read the book first to edit part of it.'),
            'readingNotes' => $schema->string()->nullable()->description('Long-form study notes in Markdown (up to 50,000 characters), shown on the book\'s public page; empty or null clears them. Replaces the whole text: read the book first to edit part of it.'),
            'status' => $schema->string()->enum(['shelf', 'wanted'])->description('Move the book to the shelf or the wishlist.'),
            'depth' => $schema->integer()->min(0)->max(5)->description('Reading depth 0 to 5.'),
            'categories' => $schema->array()->items($schema->string())->description('Existing category names; replaces the whole set, so include the ones to keep.'),
        ];
    }

    public function handle(Request $request, Catalog $catalog, ChangeBook $changeBook): Response|ResponseFactory
    {
        $input = $request->validate([
            'id' => ['required', 'string'],
            'title' => ['sometimes', 'string'],
            'authors' => ['sometimes', 'array', 'max:50'],
            'authors.*' => ['string'],
            'isbn' => ['sometimes', 'nullable', 'string'],
            'summary' => ['sometimes', 'nullable', 'string'],
            'readingNotes' => ['sometimes', 'nullable', 'string'],
            'inspectionalNotes' => ['sometimes', 'nullable', 'string'],
            'status' => ['sometimes', 'in:shelf,wanted'],
            'depth' => ['sometimes', 'integer', 'between:0,5'],
            'categories' => ['sometimes', 'array', 'max:50'],
            'categories.*' => ['string'],
        ]);

        return $catalog->guard(function () use ($input, $catalog, $changeBook) {
            $id = BookId::fromString($input['id']);
            $changes = BookChanges::none();

            if (array_key_exists('title', $input)) {
                $changes = $changes->withTitle(Title::fromString($input['title']));
            }
            if (array_key_exists('authors', $input)) {
                $changes = $changes->withAuthors(array_values(array_map(Author::fromString(...), $input['authors'])));
            }
            if (array_key_exists('isbn', $input)) {
                $changes = $changes->withIsbn(($input['isbn'] ?? '') === '' ? null : Isbn::fromString($input['isbn']));
            }
            if (array_key_exists('summary', $input)) {
                $changes = $changes->withSummary(trim($input['summary'] ?? '') === '' ? null : Summary::fromString($input['summary']));
            }
            if (array_key_exists('inspectionalNotes', $input)) {
                $changes = $changes->withInspectionalNotes(trim($input['inspectionalNotes'] ?? '') === '' ? null : InspectionalNotes::fromString($input['inspectionalNotes']));
            }
            if (array_key_exists('readingNotes', $input)) {
                $changes = $changes->withReadingNotes(trim($input['readingNotes'] ?? '') === '' ? null : ReadingNotes::fromString($input['readingNotes']));
            }
            if (array_key_exists('status', $input)) {
                $changes = $changes->withStatus(Status::from($input['status']));
            }
            if (array_key_exists('depth', $input)) {
                $changes = $changes->withDepth(Depth::from((int) $input['depth']));
            }
            if (array_key_exists('categories', $input)) {
                $changes = $changes->withCategories($catalog->categoryIds($input['categories']));
            }

            if ($changes->isEmpty()) {
                return Response::error('Nothing to change: send at least one of title, authors, isbn, summary, readingNotes, inspectionalNotes, status, depth, or categories.');
            }

            return Response::structured($catalog->document($changeBook->execute($id, $changes)));
        });
    }
}
