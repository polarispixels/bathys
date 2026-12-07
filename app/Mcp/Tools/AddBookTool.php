<?php

declare(strict_types=1);

namespace App\Mcp\Tools;

use App\Mcp\Catalog;
use Bathys\Application\AddBook;
use Bathys\Application\BookChanges;
use Bathys\Application\ChangeBook;
use Bathys\Domain\Book\Author;
use Bathys\Domain\Book\Depth;
use Bathys\Domain\Book\Isbn;
use Bathys\Domain\Book\Status;
use Bathys\Domain\Book\Summary;
use Bathys\Domain\Book\Title;
use Illuminate\Contracts\JsonSchema\JsonSchema;
use Illuminate\Support\Facades\DB;
use Laravel\Mcp\Request;
use Laravel\Mcp\Response;
use Laravel\Mcp\ResponseFactory;
use Laravel\Mcp\Server\Attributes\Description;
use Laravel\Mcp\Server\Tool;

#[Description('Add a book. A book already in the catalog (same ISBN, or same title and author) is refused with its id. The one exception: a wanted book added with status "shelf" moves to the shelf, and the other fields sent (ISBN, authors, summary, depth, categories) are then not applied (use update-book).')]
class AddBookTool extends Tool
{
    protected string $name = 'add-book';

    public function schema(JsonSchema $schema): array
    {
        return [
            'title' => $schema->string()->required()->description('The book title.'),
            'status' => $schema->string()->enum(['shelf', 'wanted'])->required()->description('"shelf" if Ryan owns it, "wanted" for the wishlist.'),
            'authors' => $schema->array()->items($schema->string())->description('Author names.'),
            'isbn' => $schema->string()->description('ISBN-10 or ISBN-13.'),
            'summary' => $schema->string()->description('A short summary (up to 2000 characters).'),
            'depth' => $schema->integer()->min(0)->max(5)->description('Reading depth 0 to 5.'),
            'categories' => $schema->array()->items($schema->string())->description('Existing category names, from list-categories.'),
        ];
    }

    public function handle(Request $request, Catalog $catalog, AddBook $addBook, ChangeBook $changeBook): Response|ResponseFactory
    {
        $input = $request->validate([
            'title' => ['required', 'string'],
            'status' => ['required', 'in:shelf,wanted'],
            'authors' => ['nullable', 'array', 'max:50'],
            'authors.*' => ['string'],
            'isbn' => ['nullable', 'string'],
            'summary' => ['nullable', 'string'],
            'depth' => ['nullable', 'integer', 'between:0,5'],
            'categories' => ['nullable', 'array', 'max:50'],
            'categories.*' => ['string'],
        ]);

        return $catalog->guard(function () use ($input, $catalog, $addBook, $changeBook) {
            // Everything is read and checked before anything is saved, so a bad category never leaves a half-made book.
            $title = Title::fromString($input['title']);
            $authors = array_values(array_map(Author::fromString(...), $input['authors'] ?? []));
            $isbn = ($input['isbn'] ?? '') === '' ? null : Isbn::fromString($input['isbn']);

            $extras = BookChanges::none();
            if (($input['summary'] ?? '') !== '') {
                $extras = $extras->withSummary(Summary::fromString($input['summary']));
            }
            if (isset($input['depth'])) {
                $extras = $extras->withDepth(Depth::from((int) $input['depth']));
            }
            if (($input['categories'] ?? []) !== []) {
                $extras = $extras->withCategories($catalog->categoryIds($input['categories']));
            }

            // One transaction: if applying the extras fails, the new book is not left behind without them.
            return DB::transaction(fn () => $this->save($input, $catalog, $addBook, $changeBook, $title, $authors, $isbn, $extras));
        });
    }

    /**
     * @param  array<string, mixed>  $input
     * @param  list<Author>  $authors
     */
    private function save(array $input, Catalog $catalog, AddBook $addBook, ChangeBook $changeBook, Title $title, array $authors, ?Isbn $isbn, BookChanges $extras): ResponseFactory
    {
        $added = $addBook->execute($title, $authors, Status::from($input['status']), $isbn);
        $book = $added->book();

        if ($added->wasMovedFromWishlist()) {
            // The wanted book keeps its own details (spec decision 23); say which sent fields were dropped.
            $dropped = array_values(array_filter(
                ['title', 'isbn', 'authors', 'summary', 'depth', 'categories'],
                fn (string $field): bool => $field !== 'title' && ($input[$field] ?? null) !== null && ($input[$field] ?? null) !== '' && ($input[$field] ?? null) !== [],
            ));
            $note = 'This book was already on the wishlist, so it was moved to the shelf. Nothing else was changed';
            $note .= $dropped === [] ? '.' : '; these were not applied: '.implode(', ', $dropped).'. Use update-book for those.';

            $document = $catalog->document($book);

            return Response::make([
                Response::text($note),
                Response::text(json_encode($document, JSON_THROW_ON_ERROR | JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE)),
            ])->withStructuredContent($document);
        }

        if (! $extras->isEmpty()) {
            $book = $changeBook->execute($book->id(), $extras);
        }

        return Response::structured($catalog->document($book));
    }
}
