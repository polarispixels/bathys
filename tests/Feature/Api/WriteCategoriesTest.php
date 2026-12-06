<?php

declare(strict_types=1);

use App\Models\BookRecord;
use App\Models\CategoryRecord;
use App\Models\User;
use Bathys\Application\AddBook;
use Bathys\Application\AddCategory;
use Bathys\Application\CategorizeBook;
use Bathys\Application\ListCategories;
use Bathys\Application\ShowBook;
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

/** @param array<string, mixed>|string $body */
function writeCategoriesSend(object $test, string $method, string $uri, array|string $body = '', string $contentType = 'application/vnd.api+json'): TestResponse
{
    return $test->call($method, $uri, [], [], [], [
        'CONTENT_TYPE' => $contentType,
        'HTTP_ACCEPT' => 'application/vnd.api+json',
    ], is_array($body) ? json_encode($body) : $body);
}

/** @return array<string, mixed> */
function writeCategoriesNew(mixed $name, string $type = 'categories'): array
{
    return ['data' => ['type' => $type, 'attributes' => ['name' => $name]]];
}

/** @return array<string, mixed> */
function writeCategoriesChange(string $id, mixed $name, string $type = 'categories'): array
{
    return ['data' => ['type' => $type, 'id' => $id, 'attributes' => ['name' => $name]]];
}

function writeCategoriesNamed(): array
{
    return array_map(fn ($category) => $category->name()->toString(), app(ListCategories::class)->execute());
}

it('adds a category with 201', function () {
    $response = writeCategoriesSend($this, 'POST', '/api/categories', writeCategoriesNew('Nature'))->assertCreated();

    expect($response->json('data.type'))->toBe('categories')
        ->and($response->json('data.attributes.name'))->toBe('Nature')
        ->and(writeCategoriesNamed())->toBe(['Nature']);
    Contract::assertResponseMatches($response, 'addCategory');
});

it('reads an ordinary application/json body too', function () {
    $response = writeCategoriesSend($this, 'POST', '/api/categories', writeCategoriesNew('Nature'), 'application/json')->assertCreated();

    Contract::assertResponseMatches($response, 'addCategory');
});

it('refuses a name already used, ignoring case, with 409 and a pointer', function () {
    app(AddCategory::class)->execute(CategoryName::fromString('Nature'));

    $response = writeCategoriesSend($this, 'POST', '/api/categories', writeCategoriesNew('NATURE'))->assertStatus(409);

    expect($response->json('errors.0.code'))->toBe('category_name_taken')
        ->and($response->json('errors.0.source.pointer'))->toBe('/data/attributes/name');
    Contract::assertResponseMatches($response, 'addCategory');
});

it('refuses a bad new category with 422 and a pointer', function (array|string $body, string $pointer) {
    $response = writeCategoriesSend($this, 'POST', '/api/categories', $body)->assertStatus(422);

    expect($response->json('errors.0.code'))->toBe('invalid_value')
        ->and($response->json('errors.0.source.pointer'))->toBe($pointer);
    Contract::assertResponseMatches($response, 'addCategory');
    expect(writeCategoriesNamed())->toBe([]);
})->with([
    'a blank name' => [writeCategoriesNew('  '), '/data/attributes/name'],
    'a name of 101 characters' => [writeCategoriesNew(str_repeat('a', 101)), '/data/attributes/name'],
    'a number for the name' => [writeCategoriesNew(12), '/data/attributes/name'],
    'a list for the name' => [writeCategoriesNew(['Nature']), '/data/attributes/name'],
    'a missing name' => [['data' => ['type' => 'categories', 'attributes' => (object) []]], '/data/attributes/name'],
    'missing attributes' => [['data' => ['type' => 'categories']], '/data/attributes'],
    'an unknown attribute' => [['data' => ['type' => 'categories', 'attributes' => ['name' => 'Nature', 'color' => 'red']]], '/data/attributes/color'],
    'a body that is not JSON' => ['{oops', ''],
]);

it('answers a wrong type with 409 id_mismatch', function () {
    $response = writeCategoriesSend($this, 'POST', '/api/categories', writeCategoriesNew('Nature', 'books'))->assertStatus(409);

    expect($response->json('errors.0.code'))->toBe('id_mismatch')
        ->and($response->json('errors.0.source.pointer'))->toBe('/data/type');
    Contract::assertResponseMatches($response, 'addCategory');
});

it('renames a category, including only its capitalization', function () {
    $id = app(AddCategory::class)->execute(CategoryName::fromString('nature'))->id()->toString();

    $changed = writeCategoriesSend($this, 'PATCH', "/api/categories/{$id}", writeCategoriesChange($id, 'Nature'), 'application/json')->assertOk();
    expect($changed->json('data.attributes.name'))->toBe('Nature');
    Contract::assertResponseMatches($changed, 'renameCategory');

    $renamed = writeCategoriesSend($this, 'PATCH', "/api/categories/{$id}", writeCategoriesChange($id, 'Wildlife'))->assertOk();
    expect($renamed->json('data.attributes.name'))->toBe('Wildlife')
        ->and(writeCategoriesNamed())->toBe(['Wildlife']);
    Contract::assertResponseMatches($renamed, 'renameCategory');
});

it('refuses to rename to another category\'s name with 409', function () {
    app(AddCategory::class)->execute(CategoryName::fromString('Essays'));
    $id = app(AddCategory::class)->execute(CategoryName::fromString('Nature'))->id()->toString();

    $response = writeCategoriesSend($this, 'PATCH', "/api/categories/{$id}", writeCategoriesChange($id, 'essays'))->assertStatus(409);

    expect($response->json('errors.0.code'))->toBe('category_name_taken')
        ->and($response->json('errors.0.source.pointer'))->toBe('/data/attributes/name');
    Contract::assertResponseMatches($response, 'renameCategory');
});

it('answers 404 when renaming a category that does not exist', function () {
    $id = '0199a000-0000-7000-8000-00000000ffff';

    $response = writeCategoriesSend($this, 'PATCH', "/api/categories/{$id}", writeCategoriesChange($id, 'Nature'))->assertNotFound();

    expect($response->json('errors.0.code'))->toBe('not_found');
    Contract::assertResponseMatches($response, 'renameCategory');
});

it('answers 409 id_mismatch for a different id or type on a rename', function (string $id, string $type, string $pointer) {
    $real = app(AddCategory::class)->execute(CategoryName::fromString('Nature'))->id()->toString();

    $response = writeCategoriesSend($this, 'PATCH', "/api/categories/{$real}", writeCategoriesChange($id === 'SAME' ? $real : $id, '', $type))->assertStatus(409);

    expect($response->json('errors.0.code'))->toBe('id_mismatch')
        ->and($response->json('errors.0.source.pointer'))->toBe($pointer);
    Contract::assertResponseMatches($response, 'renameCategory');
    expect(writeCategoriesNamed())->toBe(['Nature']);
})->with([
    'another id' => ['0199a000-0000-7000-8000-00000000ffff', 'categories', '/data/id'],
    'another type' => ['SAME', 'books', '/data/type'],
]);

it('refuses a bad rename with 422 and a pointer', function (mixed $name) {
    $id = app(AddCategory::class)->execute(CategoryName::fromString('Nature'))->id()->toString();

    $response = writeCategoriesSend($this, 'PATCH', "/api/categories/{$id}", writeCategoriesChange($id, $name))->assertStatus(422);

    expect($response->json('errors.0.source.pointer'))->toBe('/data/attributes/name');
    Contract::assertResponseMatches($response, 'renameCategory');
    expect(writeCategoriesNamed())->toBe(['Nature']);
})->with(['blank' => [''], 'a number' => [5], 'null' => [null]]);

it('removes a category with 204 and its books stay without it', function () {
    $book = app(AddBook::class)->execute(Title::fromString('Walden'))->book();
    $id = app(AddCategory::class)->execute(CategoryName::fromString('Nature'))->id();
    app(CategorizeBook::class)->execute($book->id(), $id);

    $gone = writeCategoriesSend($this, 'DELETE', '/api/categories/'.$id->toString())->assertNoContent();
    Contract::assertResponseMatches($gone, 'removeCategory');

    expect(writeCategoriesNamed())->toBe([])
        ->and(app(ShowBook::class)->execute($book->id())->categoryIds())->toBe([]);

    $again = writeCategoriesSend($this, 'DELETE', '/api/categories/'.$id->toString())->assertNotFound();
    Contract::assertResponseMatches($again, 'removeCategory');
});
