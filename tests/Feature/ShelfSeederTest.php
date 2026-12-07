<?php

declare(strict_types=1);

use App\Models\BookRecord;
use App\Models\User;
use Bathys\Application\AddBook;
use Bathys\Application\ListBooks;
use Bathys\Application\MoveBook;
use Bathys\Domain\Book\Author;
use Bathys\Domain\Book\Book;
use Bathys\Domain\Book\BookId;
use Bathys\Domain\Book\Status;
use Bathys\Domain\Book\Title;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

uses(TestCase::class, RefreshDatabase::class);

// RefreshDatabase runs every migration, and one of them seeds the first shelf,
// so each test below starts with the first eight books already present, plus
// the shelf list that a later migration loads (49 in all).

it('seeds the eight books through the use case', function () {
    // Start from empty so the seeder itself, not the migrations, does the seeding.
    BookRecord::query()->delete();
    $this->seed();

    $shelf = app(ListBooks::class)->execute(Status::OnShelf);
    $titles = array_map(fn (Book $book): string => $book->title()->toString(), $shelf);

    expect($shelf)->toHaveCount(8)
        ->and($titles[0])->toBe('Building a StoryBrand')
        ->and($titles[7])->toBe('What Color Is Your Parachute?');

    $adler = collect($shelf)->first(fn (Book $book): bool => $book->title()->toString() === 'How to Read a Book');
    expect(array_map(fn (Author $a): string => $a->toString(), $adler->authors()))
        ->toBe(['Mortimer J. Adler', 'Charles Van Doren']);
});

it('gives migration-inserted books a valid id and a UTC added-at', function () {
    foreach (app(ListBooks::class)->execute(Status::OnShelf) as $book) {
        expect(BookId::fromString($book->id()->toString()))->toBeInstanceOf(BookId::class)
            ->and($book->addedAt()->getOffset())->toBe(0);
    }
});

it('is idempotent', function () {
    // Start from empty so the seeder itself, not the migration, does the seeding.
    BookRecord::query()->delete();

    $this->seed();
    $this->seed();

    expect(app(ListBooks::class)->execute(Status::OnShelf))->toHaveCount(8);
});

it('does not create the development user', function () {
    $this->seed();

    expect(User::count())->toBe(0);
});

it('treats a book with different authors as a different book', function () {
    BookRecord::query()->delete();
    app(AddBook::class)->execute(Title::fromString('Good to Great'), [Author::fromString('Someone Else')]);

    $this->seed();

    $shelf = app(ListBooks::class)->execute(Status::OnShelf);
    $goodToGreat = array_filter($shelf, fn (Book $book): bool => $book->title()->toString() === 'Good to Great');

    expect($shelf)->toHaveCount(9)
        ->and($goodToGreat)->toHaveCount(2);
});

it('leaves a seeded book that was moved to the wishlist where it is', function () {
    BookRecord::query()->delete();
    $this->seed();
    $book = collect(app(ListBooks::class)->execute(Status::OnShelf))->first(fn (Book $b): bool => $b->title()->toString() === 'Good to Great');
    app(MoveBook::class)->execute($book->id(), Status::Wanted);

    $this->seed();

    expect(app(ListBooks::class)->execute(Status::OnShelf))->toHaveCount(7)
        ->and(app(ListBooks::class)->execute(Status::Wanted))->toHaveCount(1);
});

it('skips a seeded book whose title was recapitalized, instead of failing', function () {
    BookRecord::query()->delete();
    app(AddBook::class)->execute(Title::fromString('good to great'), [Author::fromString('Jim Collins')]);

    $this->seed();

    expect(app(ListBooks::class)->execute(Status::OnShelf))->toHaveCount(8);
});
