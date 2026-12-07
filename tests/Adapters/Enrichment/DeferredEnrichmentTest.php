<?php

declare(strict_types=1);

use App\Adapters\Enrichment\DeferredEnrichment;
use Bathys\Domain\Book\Book;
use Bathys\Domain\Book\BookId;
use Bathys\Domain\Book\Title;
use Bathys\Ports\BookRepository;
use Bathys\Ports\CoverLibrary;
use Illuminate\Support\Facades\Log;
use Tests\Doubles\FakeCoverLibrary;
use Tests\Doubles\InMemoryBookRepository;
use Tests\TestCase;

uses(TestCase::class);

const DEFERRED_BOOK_ID = '0198d6a2-1111-7000-8000-000000000001';

it('logs a failure from the enrichment instead of throwing it', function () {
    $this->withoutDefer();
    Log::spy();
    $this->mock(BookRepository::class)->shouldReceive('find')->andThrow(new RuntimeException('boom'));

    app(DeferredEnrichment::class)->request(BookId::fromString(DEFERRED_BOOK_ID));

    Log::shouldHaveReceived('warning')->once()->withArgs(
        fn (string $message, array $context) => $context['book'] === DEFERRED_BOOK_ID
            && $context['exception'] === RuntimeException::class
            && $context['message'] === 'boom'
    );
});

it('runs the enrichment for the book', function () {
    $this->withoutDefer();
    $repository = new InMemoryBookRepository;
    $repository->save(Book::add(BookId::fromString(DEFERRED_BOOK_ID), Title::fromString('Cosmos'), new DateTimeImmutable));
    $covers = new FakeCoverLibrary;
    $this->app->instance(BookRepository::class, $repository);
    $this->app->instance(CoverLibrary::class, $covers);

    app(DeferredEnrichment::class)->request(BookId::fromString(DEFERRED_BOOK_ID));

    expect($covers->calls)->toBe(1);
});
