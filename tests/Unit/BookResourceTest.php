<?php

declare(strict_types=1);

use App\Http\Resources\BookResource;
use Bathys\Domain\Book\Author;
use Bathys\Domain\Book\Book;
use Bathys\Domain\Book\BookId;
use Bathys\Domain\Book\CoverUrl;
use Bathys\Domain\Book\Depth;
use Bathys\Domain\Book\InspectionalNotes;
use Bathys\Domain\Book\Isbn;
use Bathys\Domain\Book\ReadingNotes;
use Bathys\Domain\Book\Status;
use Bathys\Domain\Book\Summary;
use Bathys\Domain\Book\Title;
use Bathys\Domain\Category\CategoryId;
use Illuminate\Http\Request;

// Calls toArray() directly: resolve() would need a booted app, and this test needs no framework.
it('serializes a book with an ISBN, a cover, a depth, and categories', function () {
    $book = new Book(
        BookId::fromString('11111111-1111-4111-8111-111111111111'),
        Title::fromString('How to Read a Book'),
        [Author::fromString('Mortimer J. Adler')],
        Status::OnShelf,
        new DateTimeImmutable('2026-01-02 03:04:05', new DateTimeZone('UTC')),
        Isbn::fromString('9780306406157'),
        CoverUrl::fromString('https://example.com/cover.jpg'),
        [
            CategoryId::fromString('22222222-2222-4222-8222-222222222222'),
            CategoryId::fromString('33333333-3333-4333-8333-333333333333'),
        ],
        Depth::ReadAnalytically,
        Summary::fromString('A <b>practical</b> guide to reading.'),
        ReadingNotes::fromString('## Unity'),
        InspectionalNotes::fromString('### The one thing'),
    );

    expect((new BookResource($book))->toArray(Request::create('/')))->toBe([
        'type' => 'books',
        'id' => '11111111-1111-4111-8111-111111111111',
        'attributes' => [
            'title' => 'How to Read a Book',
            'authors' => ['Mortimer J. Adler'],
            'isbn' => '9780306406157',
            'coverUrl' => 'https://example.com/cover.jpg',
            'status' => 'shelf',
            'depth' => 4,
            'summary' => 'A <b>practical</b> guide to reading.',
            'readingNotes' => '## Unity',
            'inspectionalNotes' => '### The one thing',
            'addedAt' => '2026-01-02T03:04:05+00:00',
        ],
        'relationships' => [
            'categories' => ['data' => [
                ['type' => 'categories', 'id' => '22222222-2222-4222-8222-222222222222'],
                ['type' => 'categories', 'id' => '33333333-3333-4333-8333-333333333333'],
            ]],
        ],
    ]);
});

it('serializes a missing summary and missing reading notes as null', function () {
    $book = Book::add(
        BookId::fromString('11111111-1111-4111-8111-111111111111'),
        Title::fromString('Dune'),
        new DateTimeImmutable('2026-01-02 03:04:05', new DateTimeZone('UTC')),
    );

    $attributes = (new BookResource($book))->toArray(Request::create('/'))['attributes'];

    expect($attributes['summary'])->toBeNull()
        ->and($attributes['readingNotes'])->toBeNull()
        ->and($attributes['inspectionalNotes'])->toBeNull();
});

it('leaves both notes attributes out when serialized for a list', function () {
    $book = Book::add(
        BookId::fromString('11111111-1111-4111-8111-111111111111'),
        Title::fromString('Dune'),
        new DateTimeImmutable('2026-01-02 03:04:05', new DateTimeZone('UTC')),
    );
    $book->writeInspectionalNotes(InspectionalNotes::fromString('### The one thing'));

    $attributes = BookResource::forList($book)->toArray(Request::create('/'))['attributes'];

    expect($attributes)->not->toHaveKeys(['readingNotes', 'inspectionalNotes'])
        ->and($attributes['title'])->toBe('Dune');
});
