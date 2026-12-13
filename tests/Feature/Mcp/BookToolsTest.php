<?php

declare(strict_types=1);

use App\Mcp\Servers\BathysServer;
use App\Mcp\Tools\AddBookTool;
use App\Mcp\Tools\GetBookTool;
use App\Mcp\Tools\ListCategoriesTool;
use App\Mcp\Tools\SearchBooksTool;
use App\Mcp\Tools\SetEditionTool;
use App\Mcp\Tools\UpdateBookTool;
use App\Models\BookRecord;
use App\Models\CategoryRecord;
use App\Models\User;
use Bathys\Application\AddBook;
use Bathys\Application\AddCategory;
use Bathys\Application\CategorizeBook;
use Bathys\Domain\Book\Author;
use Bathys\Domain\Book\BookId;
use Bathys\Domain\Book\CoverUrl;
use Bathys\Domain\Book\Isbn;
use Bathys\Domain\Book\Status;
use Bathys\Domain\Book\Title;
use Bathys\Domain\Category\CategoryId;
use Bathys\Domain\Category\CategoryName;
use Bathys\Ports\CoverLibrary;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Laravel\Mcp\Server\Testing\PendingTestResponse;
use Tests\Doubles\FakeCoverLibrary;
use Tests\TestCase;

uses(TestCase::class, RefreshDatabase::class);

beforeEach(function () {
    // The seed migrations put real books and categories in the tables, outside the test transaction.
    BookRecord::query()->delete();
    CategoryRecord::query()->delete();
    $this->user = User::factory()->create();
});

function mcp(): PendingTestResponse
{
    return BathysServer::actingAs(test()->user);
}

function shelve(string $title, array $authors = [], Status $status = Status::OnShelf, ?string $isbn = null): string
{
    $added = app(AddBook::class)->execute(
        Title::fromString($title),
        array_map(Author::fromString(...), $authors),
        $status,
        $isbn === null ? null : Isbn::fromString($isbn),
    );

    return $added->book()->id()->toString();
}

function categoryNamed(string $name): string
{
    return app(AddCategory::class)->execute(CategoryName::fromString($name))->id()->toString();
}

function titlesIn(array $document): array
{
    return array_map(fn (array $book) => $book['attributes']['title'], $document['data']);
}

it('registers the six tools on the server', function () {
    mcp()->tools()->assertRegistered([
        SearchBooksTool::class, GetBookTool::class, ListCategoriesTool::class, AddBookTool::class, UpdateBookTool::class, SetEditionTool::class,
    ]);
});

it('searches shelf books before wanted books, with their categories included', function () {
    $science = categoryNamed('Science');
    $a = shelve('Alpha Shelf', ['Ann Author']);
    shelve('Zeta Wish', status: Status::Wanted);
    app(CategorizeBook::class)->execute(BookId::fromString($a), CategoryId::fromString($science));

    $response = mcp()->tool(SearchBooksTool::class, []);

    $response->assertOk()
        ->assertStructuredContentPath('data.0.attributes.title', 'Alpha Shelf')
        ->assertStructuredContentPath('data.1.attributes.title', 'Zeta Wish')
        ->assertStructuredContentPath('included.0.attributes.name', 'Science');
});

it('filters a search by status, text, category name, and depth', function () {
    $science = categoryNamed('Deep Science');
    $id = shelve('Cosmos', ['Carl Sagan']);
    shelve('Other', ['Someone']);
    shelve('Wished Cosmos', status: Status::Wanted);
    app(CategorizeBook::class)->execute(BookId::fromString($id), CategoryId::fromString($science));

    mcp()->tool(SearchBooksTool::class, ['status' => 'shelf', 'text' => 'sagan'])
        ->assertStructuredContentCount(1, 'data');
    mcp()->tool(SearchBooksTool::class, ['status' => 'wanted'])
        ->assertStructuredContentPath('data.0.attributes.title', 'Wished Cosmos');
    mcp()->tool(SearchBooksTool::class, ['category' => '  deep   SCIENCE '])
        ->assertStructuredContentCount(1, 'data')
        ->assertStructuredContentPath('data.0.attributes.title', 'Cosmos');
    mcp()->tool(SearchBooksTool::class, ['depth' => 3])
        ->assertStructuredContentCount(0, 'data');
});

it('refuses an unknown category in a search and lists the names that exist', function () {
    categoryNamed('Science');

    mcp()->tool(SearchBooksTool::class, ['category' => 'Nope'])
        ->assertHasErrors(['There is no category named "Nope". Existing categories: Science. Use one of these names; a category cannot be created here.']);
});

it('shows one book', function () {
    $id = shelve('Cosmos', ['Carl Sagan']);

    mcp()->tool(GetBookTool::class, ['id' => $id])
        ->assertOk()
        ->assertStructuredContentPath('data.id', $id)
        ->assertStructuredContentPath('data.attributes.authors.0', 'Carl Sagan');
});

it('refuses an unknown or malformed book id', function () {
    mcp()->tool(GetBookTool::class, ['id' => '0198d6a2-1111-7000-8000-000000000000'])->assertHasErrors();
    mcp()->tool(GetBookTool::class, ['id' => 'not-a-uuid'])->assertHasErrors();
});

it('lists categories with a book count', function () {
    $science = categoryNamed('Science');
    categoryNamed('Empty');
    $id = shelve('Cosmos');
    shelve('Wished', status: Status::Wanted);
    app(CategorizeBook::class)->execute(BookId::fromString($id), CategoryId::fromString($science));

    mcp()->tool(ListCategoriesTool::class, [])
        ->assertStructuredContentPath('data.1.attributes.name', 'Science')
        ->assertStructuredContentPath('data.1.meta.bookCount', 1)
        ->assertStructuredContentPath('data.0.meta.bookCount', 0);
});

it('adds a book with every field and category names in any case', function () {
    categoryNamed('Business');

    mcp()->tool(AddBookTool::class, [
        'title' => 'Good Strategy', 'status' => 'shelf', 'authors' => ['Richard Rumelt'],
        'isbn' => '9780307886231', 'summary' => 'Diagnosis, policy, action.', 'depth' => 4, 'categories' => ['business'],
    ])->assertOk()
        ->assertStructuredContentPath('data.attributes.title', 'Good Strategy')
        ->assertStructuredContentPath('data.attributes.depth', 4)
        ->assertStructuredContentPath('data.attributes.summary', 'Diagnosis, policy, action.')
        ->assertStructuredContentPath('included.0.attributes.name', 'Business');

    expect(BookRecord::query()->count())->toBe(1);
});

it('refuses a bad category before making the book', function () {
    mcp()->tool(AddBookTool::class, ['title' => 'Ghost', 'status' => 'shelf', 'categories' => ['Nope']])
        ->assertHasErrors();

    expect(BookRecord::query()->count())->toBe(0);
});

it('refuses a blank title and an invalid ISBN, saving nothing', function () {
    mcp()->tool(AddBookTool::class, ['title' => '   ', 'status' => 'shelf'])->assertHasErrors();
    mcp()->tool(AddBookTool::class, ['title' => 'Real', 'status' => 'shelf', 'isbn' => '12345'])->assertHasErrors();

    expect(BookRecord::query()->count())->toBe(0);
});

it('refuses a repeat add by title and names the existing book id', function () {
    $id = shelve('Cosmos', ['Carl Sagan']);

    mcp()->tool(AddBookTool::class, ['title' => ' cosmos ', 'status' => 'shelf', 'authors' => ['Carl Sagan']])
        ->assertHasErrors(['Its id is '.$id]);

    expect(BookRecord::query()->count())->toBe(1);
});

it('refuses a repeat add by ISBN and names the existing book id', function () {
    $id = shelve('Cosmos', isbn: '9780307886231');

    mcp()->tool(AddBookTool::class, ['title' => 'A Different Title', 'status' => 'wanted', 'isbn' => '9780307886231'])
        ->assertHasErrors(['Its id is '.$id]);
});

it('moves a wanted book to the shelf when it is bought, and says extras were not applied', function () {
    categoryNamed('Business');
    $id = shelve('Wanted Book', status: Status::Wanted);

    mcp()->tool(AddBookTool::class, ['title' => 'Wanted Book', 'status' => 'shelf', 'depth' => 5, 'categories' => ['Business']])
        ->assertOk()
        ->assertSee('moved to the shelf')
        ->assertSee('not applied')
        ->assertStructuredContentPath('data.id', $id)
        ->assertStructuredContentPath('data.attributes.status', 'shelf')
        ->assertStructuredContentPath('data.attributes.depth', 0);

    expect(BookRecord::query()->count())->toBe(1);
});

it('names an ISBN and authors it did not apply when a wanted book is bought', function () {
    $id = shelve('Deep Work', status: Status::Wanted);

    mcp()->tool(AddBookTool::class, ['title' => 'Deep Work', 'status' => 'shelf', 'isbn' => '9780307886231', 'authors' => ['Cal Newport']])
        ->assertOk()
        ->assertSee('moved to the shelf')
        ->assertSee('isbn, authors')
        ->assertStructuredContentPath('data.id', $id)
        ->assertStructuredContentPath('data.attributes.isbn', null);
});

it('updates a book, replaces its categories, and clears an ISBN and a summary', function () {
    categoryNamed('A');
    categoryNamed('B');
    $id = shelve('Cosmos', isbn: '9780307886231');
    mcp()->tool(UpdateBookTool::class, ['id' => $id, 'summary' => 'Stars.', 'categories' => ['A']])
        ->assertStructuredContentPath('data.attributes.summary', 'Stars.');

    mcp()->tool(UpdateBookTool::class, [
        'id' => $id, 'title' => 'Cosmos 2', 'status' => 'wanted', 'depth' => 2,
        'isbn' => '', 'summary' => null, 'categories' => ['b'],
    ])->assertOk()
        ->assertStructuredContentPath('data.attributes.title', 'Cosmos 2')
        ->assertStructuredContentPath('data.attributes.status', 'wanted')
        ->assertStructuredContentPath('data.attributes.depth', 2)
        ->assertStructuredContentPath('data.attributes.isbn', null)
        ->assertStructuredContentPath('data.attributes.summary', null)
        ->assertStructuredContentCount(1, 'included')
        ->assertStructuredContentPath('included.0.attributes.name', 'B');

    mcp()->tool(UpdateBookTool::class, ['id' => $id, 'categories' => []])
        ->assertStructuredContentCount(0, 'included');
});

it('writes, keeps, and clears reading notes', function () {
    $id = shelve('Cosmos');
    $notes = "## Unity\n\nThe universe, told as a story.";

    mcp()->tool(UpdateBookTool::class, ['id' => $id, 'readingNotes' => $notes])
        ->assertOk()
        ->assertStructuredContentPath('data.attributes.readingNotes', $notes);

    mcp()->tool(UpdateBookTool::class, ['id' => $id, 'depth' => 1])
        ->assertStructuredContentPath('data.attributes.readingNotes', $notes);

    mcp()->tool(UpdateBookTool::class, ['id' => $id, 'readingNotes' => ''])
        ->assertStructuredContentPath('data.attributes.readingNotes', null);
});

it('writes, keeps, and clears inspectional notes, apart from the reading notes', function () {
    $id = shelve('Cosmos');
    $notes = "### The one thing\n\nPairs with [[Walden]].";

    mcp()->tool(UpdateBookTool::class, ['id' => $id, 'inspectionalNotes' => $notes])
        ->assertOk()
        ->assertStructuredContentPath('data.attributes.inspectionalNotes', $notes)
        ->assertStructuredContentPath('data.attributes.readingNotes', null);

    mcp()->tool(UpdateBookTool::class, ['id' => $id, 'depth' => 1])
        ->assertStructuredContentPath('data.attributes.inspectionalNotes', $notes);

    mcp()->tool(GetBookTool::class, ['id' => $id])
        ->assertStructuredContentPath('data.attributes.inspectionalNotes', $notes);

    mcp()->tool(UpdateBookTool::class, ['id' => $id, 'inspectionalNotes' => null])
        ->assertStructuredContentPath('data.attributes.inspectionalNotes', null);
});

it('leaves both kinds of notes out of search results', function () {
    $id = shelve('Cosmos');
    mcp()->tool(UpdateBookTool::class, ['id' => $id, 'inspectionalNotes' => 'Inspected.', 'readingNotes' => 'Studied.']);

    $response = mcp()->tool(SearchBooksTool::class, []);

    $response->assertOk()
        ->assertStructuredContentPath('data.0.attributes.title', 'Cosmos')
        ->assertStructuredContentPath('data.0.attributes', fn (array $attributes) => ! array_key_exists('inspectionalNotes', $attributes) && ! array_key_exists('readingNotes', $attributes));
});

it('refuses an update with nothing to change', function () {
    $id = shelve('Cosmos');

    mcp()->tool(UpdateBookTool::class, ['id' => $id])->assertHasErrors(['Nothing to change']);
});

it('refuses an update for an unknown book, an unknown category, or a repeated ISBN, changing nothing', function () {
    $id = shelve('Cosmos');
    shelve('Other', isbn: '9780307886231');

    mcp()->tool(UpdateBookTool::class, ['id' => '0198d6a2-1111-7000-8000-000000000000', 'title' => 'X'])->assertHasErrors();
    mcp()->tool(UpdateBookTool::class, ['id' => $id, 'title' => 'Renamed', 'categories' => ['Nope']])->assertHasErrors();
    mcp()->tool(UpdateBookTool::class, ['id' => $id, 'isbn' => '9780307886231'])->assertHasErrors();

    expect(BookRecord::query()->where('title', 'Renamed')->exists())->toBeFalse();
});

it('sets an edition: the ISBN, and that edition\'s cover', function () {
    $this->app->instance(CoverLibrary::class, new FakeCoverLibrary(isbnCover: CoverUrl::fromString('https://bathys.test/storage/covers/new.jpg')));
    $id = shelve('The Richest Man in Babylon', ['George S. Clason']);

    mcp()->tool(SetEditionTool::class, ['id' => $id, 'isbn' => '978-0-451-20536-0'])
        ->assertOk()
        ->assertStructuredContentPath('meta.coverReplaced', true)
        ->assertStructuredContentPath('data.attributes.isbn', '9780451205360')
        ->assertStructuredContentPath('data.attributes.coverUrl', 'https://bathys.test/storage/covers/new.jpg');
});

it('sets an edition and reports that the cover was not replaced when Open Library has none', function () {
    $this->app->instance(CoverLibrary::class, new FakeCoverLibrary);
    $id = shelve('The Richest Man in Babylon');

    mcp()->tool(SetEditionTool::class, ['id' => $id, 'isbn' => '9780451205360'])
        ->assertOk()
        ->assertStructuredContentPath('meta.coverReplaced', false)
        ->assertStructuredContentPath('data.attributes.isbn', '9780451205360');
});

it('refuses set-edition for an unknown book, a bad ISBN, or an ISBN another book holds', function () {
    $this->app->instance(CoverLibrary::class, new FakeCoverLibrary);
    $id = shelve('Mine');
    shelve('Theirs', isbn: '9780451205360');

    mcp()->tool(SetEditionTool::class, ['id' => '0198d6a2-1111-7000-8000-000000000000', 'isbn' => '9780306406157'])->assertHasErrors();
    mcp()->tool(SetEditionTool::class, ['id' => $id, 'isbn' => 'not an isbn'])->assertHasErrors();
    mcp()->tool(SetEditionTool::class, ['id' => $id, 'isbn' => '9780451205360'])
        ->assertHasErrors(['The catalog already has a book with the ISBN 9780451205360: Theirs. Its id is '.BookRecord::query()->where('title', 'Theirs')->value('id').'.']);
});
