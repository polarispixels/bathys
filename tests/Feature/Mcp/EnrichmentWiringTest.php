<?php

declare(strict_types=1);

use App\Mcp\Servers\BathysServer;
use App\Mcp\Tools\AddBookTool;
use App\Mcp\Tools\GetBookTool;
use App\Models\BookRecord;
use App\Models\CategoryRecord;
use App\Models\User;
use Bathys\Application\AddCategory;
use Bathys\Domain\Book\CoverUrl;
use Bathys\Domain\Book\Summary;
use Bathys\Domain\Category\CategoryName;
use Bathys\Ports\BookDescriber;
use Bathys\Ports\BookDescription;
use Bathys\Ports\CoverLibrary;
use Bathys\Ports\FoundCover;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\Doubles\FakeBookDescriber;
use Tests\Doubles\FakeCoverLibrary;
use Tests\TestCase;

uses(TestCase::class, RefreshDatabase::class);

it('ends an MCP add-book with the book enriched', function () {
    BookRecord::query()->delete();
    CategoryRecord::query()->delete();
    $this->withoutDefer();
    app(AddCategory::class)->execute(CategoryName::fromString('Business'));
    $this->app->instance(CoverLibrary::class, new FakeCoverLibrary(new FoundCover(CoverUrl::fromString('https://bathys.test/storage/covers/x.jpg'))));
    $this->app->instance(BookDescriber::class, new FakeBookDescriber(new BookDescription(Summary::fromString('About strategy.'), ['Business'])));
    $server = BathysServer::actingAs(User::factory()->create());

    $server->tool(AddBookTool::class, ['title' => 'Good Strategy Bad Strategy', 'status' => 'shelf'])->assertOk();

    $server->tool(GetBookTool::class, ['id' => BookRecord::query()->firstOrFail()->id])
        ->assertStructuredContentPath('data.attributes.coverUrl', 'https://bathys.test/storage/covers/x.jpg')
        ->assertStructuredContentPath('data.attributes.summary', 'About strategy.')
        ->assertStructuredContentPath('data.relationships.categories.data.0.type', 'categories');
});
