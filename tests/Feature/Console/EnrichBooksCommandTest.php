<?php

declare(strict_types=1);

use App\Models\BookRecord;
use App\Models\CategoryRecord;
use Bathys\Application\AddBook;
use Bathys\Application\AddCategory;
use Bathys\Domain\Book\CoverUrl;
use Bathys\Domain\Book\InspectionalNotes;
use Bathys\Domain\Book\Summary;
use Bathys\Domain\Book\Title;
use Bathys\Domain\Category\CategoryName;
use Bathys\Ports\BookDescriber;
use Bathys\Ports\BookDescription;
use Bathys\Ports\CoverLibrary;
use Bathys\Ports\EnrichmentRequests;
use Bathys\Ports\FoundCover;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Log;
use Tests\Doubles\FakeBookDescriber;
use Tests\Doubles\FakeCoverLibrary;
use Tests\Doubles\RecordingEnrichmentRequests;
use Tests\TestCase;

uses(TestCase::class, RefreshDatabase::class);

beforeEach(function () {
    // The seed migrations put real books in the tables, outside the test transaction.
    BookRecord::query()->delete();
    CategoryRecord::query()->delete();
    // Adding a book here must not enrich it; the command is what is under test.
    $this->app->instance(EnrichmentRequests::class, new RecordingEnrichmentRequests);
    app(AddCategory::class)->execute(CategoryName::fromString('Business'));
    $this->covers = new FakeCoverLibrary(new FoundCover(CoverUrl::fromString('https://bathys.test/storage/covers/x.jpg')));
    $this->describer = new FakeBookDescriber(new BookDescription(Summary::fromString('About strategy.'), ['Business'], InspectionalNotes::fromString('### The one thing')));
    $this->app->instance(CoverLibrary::class, $this->covers);
    $this->app->instance(BookDescriber::class, $this->describer);
});

function addBare(string $title): string
{
    return app(AddBook::class)->execute(Title::fromString($title))->book()->id()->toString();
}

it('enriches every book that is missing something and prints one line each', function () {
    addBare('Alpha');
    addBare('Beta');

    $this->artisan('bathys:enrich', ['--pause' => 0])
        ->expectsOutputToContain('Alpha: cover, summary, categories, inspectional notes')
        ->expectsOutputToContain('Beta: cover, summary, categories, inspectional notes')
        ->assertSuccessful();

    expect(BookRecord::query()->whereNotNull('cover_url')->whereNotNull('summary')->count())->toBe(2);
});

it('skips a book that has nothing missing', function () {
    addBare('Alpha');
    $this->artisan('bathys:enrich', ['--pause' => 0])->assertSuccessful();
    $callsAfterFirstRun = $this->describer->calls;

    $this->artisan('bathys:enrich', ['--pause' => 0])->assertSuccessful();

    expect($this->describer->calls)->toBe($callsAfterFirstRun);
});

it('enriches one book by id', function () {
    $id = addBare('Alpha');
    addBare('Beta');

    $this->artisan('bathys:enrich', ['id' => $id, '--pause' => 0])
        ->expectsOutputToContain('Alpha: cover, summary, categories, inspectional notes')
        ->doesntExpectOutputToContain('Beta')
        ->assertSuccessful();
});

it('reports nothing filled when the sources know nothing', function () {
    $this->app->instance(CoverLibrary::class, new FakeCoverLibrary);
    $this->app->instance(BookDescriber::class, new FakeBookDescriber);
    addBare('Alpha');

    $this->artisan('bathys:enrich', ['--pause' => 0])
        ->expectsOutputToContain('Alpha: nothing found')
        ->assertSuccessful();
});

it('fails for an unknown or malformed book id', function (string $id) {
    $this->artisan('bathys:enrich', ['id' => $id, '--pause' => 0])
        ->expectsOutputToContain('No book with that id')
        ->assertFailed();
})->with(['0198d6a2-1111-7000-8000-000000000000', 'not-a-uuid']);

it('carries on past a book that throws, and still succeeds', function () {
    addBare('Alpha');
    addBare('Beta');
    $this->app->instance(CoverLibrary::class, new FakeCoverLibrary(null, function () {
        static $first = true;
        if ($first) {
            $first = false;
            throw new RuntimeException('boom');
        }
    }));
    Log::spy();

    $this->artisan('bathys:enrich', ['--pause' => 0])
        ->expectsOutputToContain('failed (RuntimeException)')
        ->expectsOutputToContain('Beta: ')
        ->assertSuccessful();

    Log::shouldHaveReceived('warning')->once();
});

it('fails when the one book asked for throws', function () {
    $id = addBare('Alpha');
    $this->app->instance(CoverLibrary::class, new FakeCoverLibrary(null, fn () => throw new RuntimeException('boom')));

    $this->artisan('bathys:enrich', ['id' => $id, '--pause' => 0])
        ->expectsOutputToContain('Alpha: failed (RuntimeException)')
        ->assertFailed();
});

it('treats a book with all five fields as done, and one missing only inspectional notes as a target', function () {
    $id = addBare('Alpha');
    $this->artisan('bathys:enrich', ['--pause' => 0])->assertSuccessful();
    $calls = $this->describer->calls;

    $this->artisan('bathys:enrich', ['--pause' => 0])->assertSuccessful();
    expect($this->describer->calls)->toBe($calls);

    BookRecord::query()->where('id', $id)->update(['inspectional_notes' => null]);
    $this->artisan('bathys:enrich', ['--pause' => 0])
        ->expectsOutputToContain('Alpha: inspectional notes')
        ->assertSuccessful();
});
