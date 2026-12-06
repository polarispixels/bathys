<?php

declare(strict_types=1);

use App\Models\User;
use Bathys\Application\AddCategory;
use Bathys\Domain\Book\Depth;
use Bathys\Domain\Category\CategoryName;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Tests\Support\Contract;
use Tests\TestCase;

uses(TestCase::class, RefreshDatabase::class);

beforeEach(function () {
    // A migration loads the first categories; these tests start from none.
    DB::table('categories')->delete();
    $this->actingAs(User::factory()->create());
});

it('lists the categories in name order ignoring case', function () {
    $add = app(AddCategory::class);
    $add->execute(CategoryName::fromString('philosophy'));
    $add->execute(CategoryName::fromString('Art'));

    $response = $this->getJson('/api/categories')->assertOk();

    expect(array_column(array_column($response->json('data'), 'attributes'), 'name'))->toBe(['Art', 'philosophy'])
        ->and($response->json('data.0.type'))->toBe('categories');
    Contract::assertResponseMatches($response, 'listCategories');
});

it('lists no categories as an empty list', function () {
    $response = $this->getJson('/api/categories')->assertOk();

    expect($response->json('data'))->toBe([]);
    Contract::assertResponseMatches($response, 'listCategories');
});

it('lists the six depth levels with the enum words', function () {
    $response = $this->getJson('/api/depth-levels')->assertOk();

    $expected = array_map(fn (Depth $depth): array => [
        'type' => 'depth-levels',
        'id' => (string) $depth->value,
        'attributes' => ['value' => $depth->value, 'label' => $depth->label(), 'description' => $depth->description()],
    ], Depth::cases());

    expect($response->json('data'))->toBe($expected)->toHaveCount(6);
    Contract::assertResponseMatches($response, 'listDepthLevels');
});
