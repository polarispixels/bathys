<?php

declare(strict_types=1);

use App\Models\BookRecord;
use App\Models\User;
use Bathys\Application\AddBook;
use Bathys\Application\AddCategory;
use Bathys\Application\CategorizeBook;
use Bathys\Application\SetDepth;
use Bathys\Domain\Book\Author;
use Bathys\Domain\Book\Depth;
use Bathys\Domain\Book\Isbn;
use Bathys\Domain\Book\Status;
use Bathys\Domain\Book\Title;
use Bathys\Domain\Category\CategoryName;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Testing\TestResponse;
use Tests\Support\Contract;
use Tests\TestCase;

uses(TestCase::class, RefreshDatabase::class);

beforeEach(function () {
    // The seed migration puts eight books in the table, outside the test transaction.
    BookRecord::query()->delete();
    $this->actingAs(User::factory()->create());
});

/** @return list<string> The titles in a list document, in order. */
function readBooksTitles(TestResponse $response): array
{
    return array_column(array_column($response->json('data'), 'attributes'), 'title');
}

it('lists the shelf by default, in title order ignoring case', function () {
    $add = app(AddBook::class);
    $add->execute(Title::fromString('walden'));
    $add->execute(Title::fromString('Beloved'));
    $add->execute(Title::fromString('Emma'), [], Status::Wanted);

    $response = $this->getJson('/api/books')->assertOk();

    expect(readBooksTitles($response))->toBe(['Beloved', 'walden']);
    expect($response->headers->get('Content-Type'))->toBe('application/vnd.api+json');
    Contract::assertResponseMatches($response, 'listBooks');
});

it('lists the wishlist with filter[status]=wanted', function () {
    $add = app(AddBook::class);
    $add->execute(Title::fromString('Walden'));
    $add->execute(Title::fromString('Emma'), [], Status::Wanted);

    $response = $this->getJson('/api/books?filter[status]=wanted')->assertOk();

    expect(readBooksTitles($response))->toBe(['Emma']);
    Contract::assertResponseMatches($response, 'listBooks');
});

it('lists an empty shelf as an empty list', function () {
    $response = $this->getJson('/api/books')->assertOk();

    expect($response->json('data'))->toBe([]);
    Contract::assertResponseMatches($response, 'listBooks');
});

it('filters by category, depth, author, and text', function (string $query, array $titles) {
    $add = app(AddBook::class);
    $walden = $add->execute(Title::fromString('Walden'), [Author::fromString('Henry Thoreau')])->book();
    $emma = $add->execute(Title::fromString('Emma'), [Author::fromString('Jane Austen')])->book();
    $nature = app(AddCategory::class)->execute(CategoryName::fromString('Nature'));
    app(CategorizeBook::class)->execute($walden->id(), $nature->id());
    app(SetDepth::class)->execute($emma->id(), Depth::ReadAnalytically);

    $query = str_replace('{nature}', $nature->id()->toString(), $query);
    $response = $this->getJson('/api/books?'.$query)->assertOk();

    expect(readBooksTitles($response))->toBe($titles);
    Contract::assertResponseMatches($response, 'listBooks');
})->with([
    'category' => ['filter[category]={nature}', ['Walden']],
    'depth' => ['filter[depth]=4', ['Emma']],
    'author' => ['filter[author]=Jane+Austen', ['Emma']],
    'text' => ['filter[text]=THORE', ['Walden']],
    'two filters combine' => ['filter[category]={nature}&filter[depth]=4', []],
    'a blank filter is ignored' => ['filter[depth]=&filter[text]=', ['Emma', 'Walden']],
    'an unknown category gives an empty list' => ['filter[category]=0199a000-0000-7000-8000-00000000ffff', []],
]);

it('answers 422 with the parameter for a bad filter', function (string $query, string $parameter) {
    $response = $this->getJson('/api/books?'.$query)->assertStatus(422);

    expect($response->json('errors.0.code'))->toBe('invalid_value')
        ->and($response->json('errors.0.source.parameter'))->toBe($parameter);
    Contract::assertResponseMatches($response, 'listBooks');
})->with([
    'depth 7' => ['filter[depth]=7', 'filter[depth]'],
    'depth text' => ['filter[depth]=deep', 'filter[depth]'],
    'status lent' => ['filter[status]=lent', 'filter[status]'],
    'category not a uuid' => ['filter[category]=nope', 'filter[category]'],
    'text that is not UTF-8' => ['filter[text]=%FF', 'filter[text]'],
    'text with a control character' => ['filter[text]=%01abc', 'filter[text]'],
    'text with a bidi override' => ['filter[text]=%E2%80%AEabc', 'filter[text]'],
]);

it('shows one book with its categories', function () {
    $book = app(AddBook::class)->execute(Title::fromString('Walden'), [], Status::OnShelf, Isbn::fromString('9780691096100'))->book();
    $nature = app(AddCategory::class)->execute(CategoryName::fromString('Nature'));
    app(CategorizeBook::class)->execute($book->id(), $nature->id());

    $response = $this->getJson('/api/books/'.$book->id()->toString())->assertOk();

    expect($response->json('data.attributes.title'))->toBe('Walden')
        ->and($response->json('data.attributes.isbn'))->toBe('9780691096100')
        ->and($response->json('data.relationships.categories.data'))->toBe([['type' => 'categories', 'id' => $nature->id()->toString()]]);
    Contract::assertResponseMatches($response, 'showBook');
});

it('answers 404 for a book that does not exist and for an id that is not a uuid', function (string $id) {
    $response = $this->getJson('/api/books/'.$id)->assertNotFound();

    expect($response->json('errors.0.code'))->toBe('not_found');
    Contract::assertResponseMatches($response, 'showBook');
})->with([
    'unknown id' => '0199a000-0000-7000-8000-00000000ffff',
    'not a uuid' => 'not-a-uuid',
]);

it('leaves the notes out of lists and includes them on a single book', function () {
    $book = app(AddBook::class)->execute(Title::fromString('Walden'))->book();
    DB::table('books')->where('id', $book->id()->toString())->update(['reading_notes' => 'Studied.', 'inspectional_notes' => 'Inspected.']);

    $list = $this->getJson('/api/books')->assertOk();
    $one = $this->getJson('/api/books/'.$book->id()->toString())->assertOk();

    expect($list->json('data.0.attributes'))->not->toHaveKeys(['readingNotes', 'inspectionalNotes'])
        ->and($one->json('data.attributes.readingNotes'))->toBe('Studied.')
        ->and($one->json('data.attributes.inspectionalNotes'))->toBe('Inspected.');
    Contract::assertResponseMatches($list, 'listBooks');
    Contract::assertResponseMatches($one, 'showBook');
});
