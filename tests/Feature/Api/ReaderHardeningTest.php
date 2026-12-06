<?php

declare(strict_types=1);

use App\Http\Api\ReadsBookChange;
use App\Http\Api\ReadsNewBook;
use App\Models\BookRecord;
use App\Models\CategoryRecord;
use App\Models\User;
use Bathys\Application\AddBook;
use Bathys\Application\AddCategory;
use Bathys\Domain\Book\Title;
use Bathys\Domain\Category\CategoryName;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Testing\TestResponse;
use Tests\Support\Contract;
use Tests\TestCase;

uses(TestCase::class, RefreshDatabase::class);

beforeEach(function () {
    BookRecord::query()->delete();
    CategoryRecord::query()->delete();
    $this->actingAs(User::factory()->create());
});

/** Sends a raw JSON text, because PHP arrays cannot spell an object with a member named "0". */
function hardeningSend(object $test, string $method, string $uri, string $json): TestResponse
{
    return $test->call($method, $uri, [], [], [], [
        'CONTENT_TYPE' => 'application/vnd.api+json',
        'HTTP_ACCEPT' => 'application/vnd.api+json',
    ], $json);
}

function hardeningBookId(): string
{
    return app(AddBook::class)->execute(Title::fromString('Old title'))->book()->id()->toString();
}

it('refuses a member named only of digits with 422, not 500', function (string $operation, string $where, string $pointer) {
    $bookId = hardeningBookId();
    $categoryId = app(AddCategory::class)->execute(CategoryName::fromString('Nature'))->id()->toString();

    [$method, $uri, $data] = match ($operation) {
        'addBook' => ['POST', '/api/books', '{"type":"books","attributes":{"title":"A"}}'],
        'changeBook' => ['PATCH', "/api/books/{$bookId}", "{\"type\":\"books\",\"id\":\"{$bookId}\",\"attributes\":{\"title\":\"A\"},\"relationships\":{}}"],
        'addCategory' => ['POST', '/api/categories', '{"type":"categories","attributes":{"name":"A"}}'],
        'renameCategory' => ['PATCH', "/api/categories/{$categoryId}", "{\"type\":\"categories\",\"id\":\"{$categoryId}\",\"attributes\":{\"name\":\"A\"}}"],
    };

    $document = json_decode($data);
    match ($where) {
        'data' => $document->{'0'} = 1,
        'attributes' => $document->attributes->{'0'} = 1,
        'relationships' => $document->relationships->{'0'} = 1,
    };

    $response = hardeningSend($this, $method, $uri, json_encode(['data' => $document]))->assertStatus(422);

    expect($response->json('errors.0.code'))->toBe('invalid_value')
        ->and($response->json('errors.0.source.pointer'))->toBe($pointer);
    Contract::assertResponseMatches($response, $operation);
})->with(function () {
    // POST documents have no `relationships` member at all, so only PATCH /books can carry one.
    return [
        'addBook data' => ['addBook', 'data', '/data/0'],
        'addBook attributes' => ['addBook', 'attributes', '/data/attributes/0'],
        'changeBook data' => ['changeBook', 'data', '/data/0'],
        'changeBook attributes' => ['changeBook', 'attributes', '/data/attributes/0'],
        'changeBook relationships' => ['changeBook', 'relationships', '/data/relationships/0'],
        'addCategory data' => ['addCategory', 'data', '/data/0'],
        'addCategory attributes' => ['addCategory', 'attributes', '/data/attributes/0'],
        'renameCategory data' => ['renameCategory', 'data', '/data/0'],
        'renameCategory attributes' => ['renameCategory', 'attributes', '/data/attributes/0'],
    ];
});

it('shows a hostile member name safely in the detail and the pointer', function () {
    $name = "bad\nname\u{202E}".str_repeat('x', 300);
    $body = json_encode(['data' => ['type' => 'categories', 'attributes' => ['name' => 'A', $name => 1]]]);

    $response = hardeningSend($this, 'POST', '/api/categories', $body)->assertStatus(422);

    $detail = $response->json('errors.0.detail');
    $pointer = $response->json('errors.0.source.pointer');
    expect($detail)->not->toMatch('/[\p{Cc}\p{Cf}]/u')
        ->and(mb_strlen($detail))->toBeLessThan(200)
        ->and($pointer)->not->toMatch('/[\p{Cc}\p{Cf}]/u')
        ->and(mb_strlen($pointer))->toBeLessThan(200);
    Contract::assertResponseMatches($response, 'addCategory');
});

it('refuses more authors than the contract allows, with one error at the list', function (string $method) {
    $id = hardeningBookId();
    $authors = array_map(fn (int $i): string => "Author {$i}", range(1, ReadsNewBook::MAX_AUTHORS + 1));

    [$uri, $data, $operation] = $method === 'POST'
        ? ['/api/books', ['type' => 'books', 'attributes' => ['title' => 'A', 'authors' => $authors]], 'addBook']
        : ["/api/books/{$id}", ['type' => 'books', 'id' => $id, 'attributes' => ['authors' => $authors]], 'changeBook'];

    $response = hardeningSend($this, $method, $uri, json_encode(['data' => $data]))->assertStatus(422);

    expect($response->json('errors'))->toHaveCount(1)
        ->and($response->json('errors.0.source.pointer'))->toBe('/data/attributes/authors');
    Contract::assertResponseMatches($response, $operation);
})->with(['POST', 'PATCH']);

it('accepts exactly the most authors the contract allows', function () {
    $authors = array_map(fn (int $i): string => "Author {$i}", range(1, ReadsNewBook::MAX_AUTHORS));

    $response = hardeningSend($this, 'POST', '/api/books', json_encode(['data' => ['type' => 'books', 'attributes' => ['title' => 'A', 'authors' => $authors]]]))->assertCreated();

    Contract::assertResponseMatches($response, 'addBook');
});

it('refuses more category links than the contract allows, with one error at the list', function () {
    $id = hardeningBookId();
    $links = array_map(fn (int $i): array => ['type' => 'categories', 'id' => sprintf('0199a000-0000-7000-8000-%012d', $i)], range(1, ReadsBookChange::MAX_CATEGORIES + 1));

    $response = hardeningSend($this, 'PATCH', "/api/books/{$id}", json_encode(['data' => [
        'type' => 'books', 'id' => $id, 'relationships' => ['categories' => ['data' => $links]],
    ]]))->assertStatus(422);

    expect($response->json('errors'))->toHaveCount(1)
        ->and($response->json('errors.0.source.pointer'))->toBe('/data/relationships/categories/data');
    Contract::assertResponseMatches($response, 'changeBook');
});

it('refuses an ISBN longer than the contract allows, before reading it', function (string $method) {
    $id = hardeningBookId();
    $isbn = '9780141439587'.str_repeat(' ', 104);

    [$uri, $data, $operation] = $method === 'POST'
        ? ['/api/books', ['type' => 'books', 'attributes' => ['title' => 'A', 'isbn' => $isbn]], 'addBook']
        : ["/api/books/{$id}", ['type' => 'books', 'id' => $id, 'attributes' => ['isbn' => $isbn]], 'changeBook'];

    $response = hardeningSend($this, $method, $uri, json_encode(['data' => $data]))->assertStatus(422);

    expect($response->json('errors.0.source.pointer'))->toBe('/data/attributes/isbn');
    Contract::assertResponseMatches($response, $operation);
})->with(['POST', 'PATCH']);
