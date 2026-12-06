<?php

declare(strict_types=1);

use App\Models\BookRecord;
use App\Models\User;
use Bathys\Application\AddBook;
use Bathys\Application\AddCategory;
use Bathys\Application\CategorizeBook;
use Bathys\Application\ShowBook;
use Bathys\Domain\Book\Book;
use Bathys\Domain\Book\BookId;
use Bathys\Domain\Book\CoverUrl;
use Bathys\Domain\Book\Depth;
use Bathys\Domain\Book\Isbn;
use Bathys\Domain\Book\Status;
use Bathys\Domain\Book\Title;
use Bathys\Domain\Category\CategoryName;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Testing\TestResponse;
use Tests\Support\Contract;
use Tests\TestCase;

uses(TestCase::class, RefreshDatabase::class);

beforeEach(function () {
    // The seed migration puts eight books in the table, outside the test transaction.
    BookRecord::query()->delete();
    $this->actingAs(User::factory()->create());
});

/**
 * Sends a body as given: an array is encoded as JSON, a string is sent as is.
 * The default media type is the contract's own; tests pass another to prove both work.
 *
 * @param  array<string, mixed>|string  $body
 */
function writeBooksSend(object $test, string $method, string $uri, array|string $body = '', string $contentType = 'application/vnd.api+json'): TestResponse
{
    return $test->call($method, $uri, [], [], [], [
        'CONTENT_TYPE' => $contentType,
        'HTTP_ACCEPT' => 'application/vnd.api+json',
    ], is_array($body) ? json_encode($body) : $body);
}

/** @param array<string, mixed> $attributes */
function writeBooksNew(array $attributes, string $type = 'books'): array
{
    return ['data' => ['type' => $type, 'attributes' => $attributes]];
}

/**
 * @param  array<string, mixed>  $attributes
 * @param  array<string, mixed>  $extra  more members of `data`
 */
function writeBooksChange(string $id, array $attributes = [], array $extra = []): array
{
    $data = ['type' => 'books', 'id' => $id, ...$extra];
    if ($attributes !== []) {
        $data['attributes'] = $attributes;
    }

    return ['data' => $data];
}

function writeBooksStored(string $id): Book
{
    return app(ShowBook::class)->execute(BookId::fromString($id));
}

// ---- POST /books ---------------------------------------------------------

it('adds a book with only a title, on the shelf, and says where it is', function () {
    $response = writeBooksSend($this, 'POST', '/api/books', writeBooksNew(['title' => 'Walden']))->assertCreated();

    $id = $response->json('data.id');
    expect($response->json('data.attributes.status'))->toBe('shelf')
        ->and($response->json('data.attributes.authors'))->toBe([])
        ->and($response->json('data.attributes.isbn'))->toBeNull()
        ->and($response->headers->get('Location'))->toEndWith('/api/books/'.$id)
        ->and(writeBooksStored($id)->title()->toString())->toBe('Walden');
    Contract::assertResponseMatches($response, 'addBook');
});

it('adds a book with every member', function () {
    $response = writeBooksSend($this, 'POST', '/api/books', writeBooksNew([
        'title' => 'Emma',
        'authors' => ['Jane Austen', 'A. Editor'],
        'isbn' => '9780141439587',
        'coverUrl' => 'https://example.com/emma.jpg',
        'status' => 'wanted',
    ]))->assertCreated();

    expect($response->json('data.attributes'))->toMatchArray([
        'title' => 'Emma',
        'authors' => ['Jane Austen', 'A. Editor'],
        'isbn' => '9780141439587',
        'coverUrl' => 'https://example.com/emma.jpg',
        'status' => 'wanted',
        'depth' => 0,
    ]);
    Contract::assertResponseMatches($response, 'addBook');
});

it('reads an ordinary application/json body too', function () {
    $response = writeBooksSend($this, 'POST', '/api/books', writeBooksNew(['title' => 'Walden']), 'application/json')->assertCreated();

    Contract::assertResponseMatches($response, 'addBook');
});

it('takes an ISBN-10 with hyphens and stores 13 digits', function () {
    $response = writeBooksSend($this, 'POST', '/api/books', writeBooksNew(['title' => 'Walden', 'isbn' => '0-14-143958-0']))->assertCreated();

    expect($response->json('data.attributes.isbn'))->toBe('9780141439587');
    Contract::assertResponseMatches($response, 'addBook');
});

it('stores an http cover as https', function () {
    $response = writeBooksSend($this, 'POST', '/api/books', writeBooksNew(['title' => 'Walden', 'coverUrl' => 'http://example.com/a.jpg']))->assertCreated();

    expect($response->json('data.attributes.coverUrl'))->toBe('https://example.com/a.jpg');
    Contract::assertResponseMatches($response, 'addBook');
});

it('moves a wanted book to the shelf and answers 200 with the same id', function () {
    $wanted = app(AddBook::class)->execute(Title::fromString('Walden'), [], Status::Wanted, Isbn::fromString('9780141439587'))->book();

    $response = writeBooksSend($this, 'POST', '/api/books', writeBooksNew(['title' => 'Another title', 'isbn' => '9780141439587']))->assertOk();

    expect($response->json('data.id'))->toBe($wanted->id()->toString())
        ->and($response->json('data.attributes.title'))->toBe('Walden')
        ->and($response->json('data.attributes.status'))->toBe('shelf')
        ->and($response->headers->has('Location'))->toBeFalse();
    Contract::assertResponseMatches($response, 'addBook');
});

it('refuses a repeat ISBN with 409 and names the book already there', function () {
    $existing = app(AddBook::class)->execute(Title::fromString('Walden'), [], Status::OnShelf, Isbn::fromString('9780141439587'))->book();

    $response = writeBooksSend($this, 'POST', '/api/books', writeBooksNew(['title' => 'Again', 'isbn' => '9780141439587']))->assertStatus(409);

    expect($response->json('errors.0.code'))->toBe('book_already_in_catalog')
        ->and($response->json('errors.0.meta.existingBookId'))->toBe($existing->id()->toString());
    Contract::assertResponseMatches($response, 'addBook');
});

it('reports every bad value at once, each with its own pointer', function () {
    $response = writeBooksSend($this, 'POST', '/api/books', writeBooksNew(['title' => '   ', 'isbn' => '12345']))->assertStatus(422);

    expect(array_column($response->json('errors'), 'code'))->toBe(['invalid_value', 'invalid_value'])
        ->and(array_column(array_column($response->json('errors'), 'source'), 'pointer'))
        ->toBe(['/data/attributes/title', '/data/attributes/isbn']);
    expect($response->json('errors.0.detail'))->toBeString()->not->toBe('');
    Contract::assertResponseMatches($response, 'addBook');
});

it('refuses a bad new book with 422 and a pointer', function (array $body, string $pointer) {
    $response = writeBooksSend($this, 'POST', '/api/books', $body)->assertStatus(422);

    expect($response->json('errors.0.code'))->toBe('invalid_value')
        ->and($response->json('errors.0.source.pointer'))->toBe($pointer);
    Contract::assertResponseMatches($response, 'addBook');
    expect(BookRecord::query()->count())->toBe(0);
})->with([
    'a missing title' => [writeBooksNew(['authors' => []]), '/data/attributes/title'],
    'missing attributes' => [['data' => ['type' => 'books']], '/data/attributes'],
    'an unknown attribute' => [writeBooksNew(['title' => 'Walden', 'pages' => 300]), '/data/attributes/pages'],
    'depth is not a new-book attribute' => [writeBooksNew(['title' => 'Walden', 'depth' => 3]), '/data/attributes/depth'],
    'an unknown member of data' => [['data' => ['type' => 'books', 'attributes' => ['title' => 'Walden'], 'meta' => []]], '/data/meta'],
    'an id from the client' => [['data' => ['type' => 'books', 'id' => '0199a000-0000-7000-8000-000000000001', 'attributes' => ['title' => 'Walden']]], '/data/id'],
    'a title of 501 characters' => [writeBooksNew(['title' => str_repeat('a', 501)]), '/data/attributes/title'],
    'a number for a title' => [writeBooksNew(['title' => 42]), '/data/attributes/title'],
    'null for a title' => [writeBooksNew(['title' => null]), '/data/attributes/title'],
    'authors that is not a list' => [writeBooksNew(['title' => 'Walden', 'authors' => 'Thoreau']), '/data/attributes/authors'],
    'authors that is an object' => [writeBooksNew(['title' => 'Walden', 'authors' => ['name' => 'Thoreau']]), '/data/attributes/authors'],
    'an author that is not text' => [writeBooksNew(['title' => 'Walden', 'authors' => ['Thoreau', 7]]), '/data/attributes/authors/1'],
    'a blank author' => [writeBooksNew(['title' => 'Walden', 'authors' => ['']]), '/data/attributes/authors/0'],
    'a number for the isbn' => [writeBooksNew(['title' => 'Walden', 'isbn' => 9780141439587]), '/data/attributes/isbn'],
    'a number for the cover' => [writeBooksNew(['title' => 'Walden', 'coverUrl' => 5]), '/data/attributes/coverUrl'],
    'a cover that is not a url' => [writeBooksNew(['title' => 'Walden', 'coverUrl' => 'javascript:alert(1)']), '/data/attributes/coverUrl'],
    'a status that is not offered' => [writeBooksNew(['title' => 'Walden', 'status' => 'lent']), '/data/attributes/status'],
    'a number for the status' => [writeBooksNew(['title' => 'Walden', 'status' => 1]), '/data/attributes/status'],
    'data that is a list' => [['data' => []], '/data'],
    'no data at all' => [['meta' => []], '/data'],
    'attributes that is a list' => [['data' => ['type' => 'books', 'attributes' => ['Walden']]], '/data/attributes'],
    'a JSON list as the document' => [[], ''],
]);

it('refuses a body that is not JSON with 422 at the document root', function (string $body) {
    $response = writeBooksSend($this, 'POST', '/api/books', $body)->assertStatus(422);

    expect($response->json('errors.0.code'))->toBe('invalid_value')
        ->and($response->json('errors.0.source.pointer'))->toBe('');
    Contract::assertResponseMatches($response, 'addBook');
})->with([
    'plain text' => ['not json'],
    'an empty body' => [''],
    'a JSON string' => ['"Walden"'],
]);

it('answers a wrong type with 409 id_mismatch pointing at the type', function () {
    $response = writeBooksSend($this, 'POST', '/api/books', writeBooksNew(['title' => 'Walden'], 'categories'))->assertStatus(409);

    expect($response->json('errors.0.code'))->toBe('id_mismatch')
        ->and($response->json('errors.0.source.pointer'))->toBe('/data/type');
    Contract::assertResponseMatches($response, 'addBook');
});

// ---- PATCH /books/{id} ---------------------------------------------------

it('changes only the title and leaves the rest', function () {
    $book = app(AddBook::class)->execute(Title::fromString('Walden'), [], Status::OnShelf, Isbn::fromString('9780141439587'))->book();
    $id = $book->id()->toString();

    $response = writeBooksSend($this, 'PATCH', "/api/books/{$id}", writeBooksChange($id, ['title' => 'Walden; or, Life in the Woods']))->assertOk();

    expect($response->json('data.attributes.title'))->toBe('Walden; or, Life in the Woods')
        ->and($response->json('data.attributes.isbn'))->toBe('9780141439587')
        ->and($response->json('data.attributes.status'))->toBe('shelf');
    Contract::assertResponseMatches($response, 'changeBook');
});

it('changes every part at once, reading application/json too', function () {
    $book = app(AddBook::class)->execute(Title::fromString('Walden'))->book();
    $id = $book->id()->toString();
    $nature = app(AddCategory::class)->execute(CategoryName::fromString('Nature'));

    $response = writeBooksSend($this, 'PATCH', "/api/books/{$id}", writeBooksChange($id, [
        'title' => 'Emma',
        'authors' => ['Jane Austen'],
        'isbn' => '9780141439587',
        'coverUrl' => 'https://example.com/emma.jpg',
        'status' => 'wanted',
        'depth' => 4,
    ], ['relationships' => ['categories' => ['data' => [['type' => 'categories', 'id' => $nature->id()->toString()]]]]]), 'application/json')->assertOk();

    expect($response->json('data.attributes'))->toMatchArray([
        'title' => 'Emma',
        'authors' => ['Jane Austen'],
        'isbn' => '9780141439587',
        'coverUrl' => 'https://example.com/emma.jpg',
        'status' => 'wanted',
        'depth' => 4,
    ])->and($response->json('data.relationships.categories.data'))->toBe([['type' => 'categories', 'id' => $nature->id()->toString()]]);
    Contract::assertResponseMatches($response, 'changeBook');
});

it('clears the isbn and the cover with null, and keeps them when absent', function () {
    $book = app(AddBook::class)->execute(Title::fromString('Walden'), [], Status::OnShelf, Isbn::fromString('9780141439587'), CoverUrl::fromString('https://example.com/a.jpg'))->book();
    $id = $book->id()->toString();

    $kept = writeBooksSend($this, 'PATCH', "/api/books/{$id}", writeBooksChange($id, ['title' => 'Walden II']))->assertOk();
    expect($kept->json('data.attributes.isbn'))->toBe('9780141439587')
        ->and($kept->json('data.attributes.coverUrl'))->toBe('https://example.com/a.jpg');
    Contract::assertResponseMatches($kept, 'changeBook');

    $cleared = writeBooksSend($this, 'PATCH', "/api/books/{$id}", writeBooksChange($id, ['isbn' => null, 'coverUrl' => null]))->assertOk();
    expect($cleared->json('data.attributes.isbn'))->toBeNull()
        ->and($cleared->json('data.attributes.coverUrl'))->toBeNull()
        ->and(writeBooksStored($id)->isbn())->toBeNull();
    Contract::assertResponseMatches($cleared, 'changeBook');
});

it('sets depth 5 and refuses depth 7', function () {
    $id = app(AddBook::class)->execute(Title::fromString('Walden'))->book()->id()->toString();

    $ok = writeBooksSend($this, 'PATCH', "/api/books/{$id}", writeBooksChange($id, ['depth' => 5]))->assertOk();
    expect($ok->json('data.attributes.depth'))->toBe(5);
    Contract::assertResponseMatches($ok, 'changeBook');

    $bad = writeBooksSend($this, 'PATCH', "/api/books/{$id}", writeBooksChange($id, ['depth' => 7]))->assertStatus(422);
    expect($bad->json('errors.0.source.pointer'))->toBe('/data/attributes/depth')
        ->and(writeBooksStored($id)->depth())->toBe(Depth::ReadSyntopically);
    Contract::assertResponseMatches($bad, 'changeBook');
});

it('replaces the categories as a whole, and an empty list empties them', function () {
    $book = app(AddBook::class)->execute(Title::fromString('Walden'))->book();
    $id = $book->id()->toString();
    $nature = app(AddCategory::class)->execute(CategoryName::fromString('Nature'));
    $essays = app(AddCategory::class)->execute(CategoryName::fromString('Essays'));
    app(CategorizeBook::class)->execute($book->id(), $nature->id());

    $replaced = writeBooksSend($this, 'PATCH', "/api/books/{$id}", writeBooksChange($id, [], [
        'relationships' => ['categories' => ['data' => [['type' => 'categories', 'id' => $essays->id()->toString()]]]],
    ]))->assertOk();
    expect($replaced->json('data.relationships.categories.data'))->toBe([['type' => 'categories', 'id' => $essays->id()->toString()]]);
    Contract::assertResponseMatches($replaced, 'changeBook');

    $emptied = writeBooksSend($this, 'PATCH', "/api/books/{$id}", writeBooksChange($id, [], [
        'relationships' => ['categories' => ['data' => []]],
    ]))->assertOk();
    expect($emptied->json('data.relationships.categories.data'))->toBe([]);
    Contract::assertResponseMatches($emptied, 'changeBook');
});

it('answers 404 with a pointer to the missing category and changes nothing', function () {
    $id = app(AddBook::class)->execute(Title::fromString('Old title'))->book()->id()->toString();
    $nature = app(AddCategory::class)->execute(CategoryName::fromString('Nature'));
    $missing = '0199a000-0000-7000-8000-00000000ffff';

    $response = writeBooksSend($this, 'PATCH', "/api/books/{$id}", writeBooksChange($id, ['title' => 'New title'], [
        'relationships' => ['categories' => ['data' => [
            ['type' => 'categories', 'id' => $nature->id()->toString()],
            ['type' => 'categories', 'id' => $missing],
        ]]],
    ]))->assertNotFound();

    expect($response->json('errors.0.code'))->toBe('not_found')
        ->and($response->json('errors.0.source.pointer'))->toBe('/data/relationships/categories/data/1');
    Contract::assertResponseMatches($response, 'changeBook');

    // Read back from the database: the good title sent alongside must not have been saved.
    $stored = writeBooksStored($id);
    expect($stored->title()->toString())->toBe('Old title')
        ->and($stored->categoryIds())->toBe([]);
});

it('answers 409 for another book\'s isbn and changes nothing', function () {
    app(AddBook::class)->execute(Title::fromString('Held'), [], Status::OnShelf, Isbn::fromString('9780141439587'));
    $id = app(AddBook::class)->execute(Title::fromString('Old title'))->book()->id()->toString();

    $response = writeBooksSend($this, 'PATCH', "/api/books/{$id}", writeBooksChange($id, ['title' => 'New title', 'isbn' => '9780141439587']))->assertStatus(409);

    expect($response->json('errors.0.code'))->toBe('book_already_in_catalog')
        ->and($response->json('errors.0.meta.existingBookId'))->toBeString()
        ->and(writeBooksStored($id)->title()->toString())->toBe('Old title');
    Contract::assertResponseMatches($response, 'changeBook');
});

it('answers 409 id_mismatch for a different id, a wrong type, and checks before values', function (array $data, string $pointer) {
    $id = app(AddBook::class)->execute(Title::fromString('Old title'))->book()->id()->toString();
    // 'SAME' stands for the real id, so a case that means to be wrong in one way is wrong in only that way.
    $data = array_map(fn (mixed $value) => $value === 'SAME' ? $id : $value, $data);

    // The title is blank too: the mismatch must win over the bad value.
    $response = writeBooksSend($this, 'PATCH', "/api/books/{$id}", ['data' => [...$data, 'attributes' => ['title' => '']]])->assertStatus(409);

    expect($response->json('errors'))->toHaveCount(1)
        ->and($response->json('errors.0.code'))->toBe('id_mismatch')
        ->and($response->json('errors.0.source.pointer'))->toBe($pointer);
    Contract::assertResponseMatches($response, 'changeBook');
    expect(writeBooksStored($id)->title()->toString())->toBe('Old title');
})->with([
    'another id' => [['type' => 'books', 'id' => '0199a000-0000-7000-8000-00000000ffff'], '/data/id'],
    'an id that is not text' => [['type' => 'books', 'id' => 7], '/data/id'],
    'another type' => [['type' => 'categories', 'id' => 'SAME'], '/data/type'],
]);

it('uses the id in the address, whatever case the body writes it in', function () {
    $id = app(AddBook::class)->execute(Title::fromString('Old title'))->book()->id()->toString();

    $response = writeBooksSend($this, 'PATCH', "/api/books/{$id}", writeBooksChange(strtoupper($id), ['title' => 'New title']))->assertOk();

    expect($response->json('data.id'))->toBe($id);
    Contract::assertResponseMatches($response, 'changeBook');
});

it('refuses bad changes with 422, a pointer, and no change', function (array $attributes, array $extra, string $pointer) {
    $id = app(AddBook::class)->execute(Title::fromString('Old title'))->book()->id()->toString();

    $response = writeBooksSend($this, 'PATCH', "/api/books/{$id}", writeBooksChange($id, $attributes, $extra))->assertStatus(422);

    expect($response->json('errors.0.code'))->toBe('invalid_value')
        ->and($response->json('errors.0.source.pointer'))->toBe($pointer);
    Contract::assertResponseMatches($response, 'changeBook');
    expect(writeBooksStored($id)->title()->toString())->toBe('Old title');
})->with([
    'a numeric title' => [['title' => 12], [], '/data/attributes/title'],
    'authors that is a string' => [['authors' => 'Thoreau'], [], '/data/attributes/authors'],
    'an author that is not text' => [['authors' => [['name' => 'x']]], [], '/data/attributes/authors/0'],
    'depth as a string' => [['depth' => '3'], [], '/data/attributes/depth'],
    'depth as an object' => [['depth' => ['level' => 3]], [], '/data/attributes/depth'],
    'depth as a float' => [['depth' => 3.5], [], '/data/attributes/depth'],
    'depth as a boolean' => [['depth' => true], [], '/data/attributes/depth'],
    'a negative depth' => [['depth' => -1], [], '/data/attributes/depth'],
    'an unknown attribute' => [['pages' => 300], [], '/data/attributes/pages'],
    'an unknown member of data' => [[], ['links' => []], '/data/links'],
    'an unknown relationship' => [[], ['relationships' => ['authors' => ['data' => []]]], '/data/relationships/authors'],
    'relationships that is a list' => [[], ['relationships' => []], '/data/relationships'],
    'categories that is not an object' => [[], ['relationships' => ['categories' => 'x']], '/data/relationships/categories'],
    'categories without data' => [[], ['relationships' => ['categories' => (object) []]], '/data/relationships/categories/data'],
    'categories data that is an object' => [[], ['relationships' => ['categories' => ['data' => (object) ['type' => 'categories']]]], '/data/relationships/categories/data'],
    'an entry that is a string' => [[], ['relationships' => ['categories' => ['data' => ['abc']]]], '/data/relationships/categories/data/0'],
    'an entry of the wrong type' => [[], ['relationships' => ['categories' => ['data' => [['type' => 'books', 'id' => '0199a000-0000-7000-8000-00000000ffff']]]]], '/data/relationships/categories/data/0/type'],
    'an entry without an id' => [[], ['relationships' => ['categories' => ['data' => [['type' => 'categories']]]]], '/data/relationships/categories/data/0/id'],
    'an entry with a numeric id' => [[], ['relationships' => ['categories' => ['data' => [['type' => 'categories', 'id' => 5]]]]], '/data/relationships/categories/data/0/id'],
    'an entry whose id is not a uuid' => [[], ['relationships' => ['categories' => ['data' => [['type' => 'categories', 'id' => 'nope']]]]], '/data/relationships/categories/data/0/id'],
]);

it('answers 200 and the book unchanged for an empty change', function () {
    $id = app(AddBook::class)->execute(Title::fromString('Walden'))->book()->id()->toString();

    $response = writeBooksSend($this, 'PATCH', "/api/books/{$id}", writeBooksChange($id))->assertOk();

    expect($response->json('data.attributes.title'))->toBe('Walden');
    Contract::assertResponseMatches($response, 'changeBook');
});

it('answers 404 when changing a book that does not exist', function () {
    $id = '0199a000-0000-7000-8000-00000000ffff';

    $response = writeBooksSend($this, 'PATCH', "/api/books/{$id}", writeBooksChange($id, ['title' => 'x']))->assertNotFound();

    expect($response->json('errors.0.code'))->toBe('not_found')
        ->and($response->json('errors.0.source'))->toBeNull();
    Contract::assertResponseMatches($response, 'changeBook');
});

// ---- DELETE /books/{id} --------------------------------------------------

it('removes a book with 204, and a second removal is 404', function () {
    $id = app(AddBook::class)->execute(Title::fromString('Walden'))->book()->id()->toString();

    $gone = writeBooksSend($this, 'DELETE', "/api/books/{$id}")->assertNoContent();
    Contract::assertResponseMatches($gone, 'removeBook');
    expect(BookRecord::query()->count())->toBe(0);

    $again = writeBooksSend($this, 'DELETE', "/api/books/{$id}")->assertNotFound();
    Contract::assertResponseMatches($again, 'removeBook');
});
