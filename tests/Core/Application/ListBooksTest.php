<?php

declare(strict_types=1);

use Bathys\Application\BookFilter;
use Bathys\Application\ListBooks;
use Bathys\Domain\Book\Author;
use Bathys\Domain\Book\Book;
use Bathys\Domain\Book\BookId;
use Bathys\Domain\Book\Status;
use Bathys\Domain\Book\Title;
use Tests\Doubles\InMemoryBookRepository;

function listBooksBookNamed(string $n, string $title, Status $status = Status::OnShelf): Book
{
    return Book::add(
        BookId::fromString('00000000-0000-7000-8000-00000000000'.$n),
        Title::fromString($title),
        new DateTimeImmutable('2026-11-07T15:04:05+00:00'),
        $status,
    );
}

it('lists shelf books by title, ignoring case', function () {
    $repo = new InMemoryBookRepository;
    $repo->save(listBooksBookNamed('1', 'the Checklist Manifesto'));
    $repo->save(listBooksBookNamed('2', 'Secrets of Closing the Sale'));
    $repo->save(listBooksBookNamed('3', 'Rich Dad Poor Dad'));
    $repo->save(listBooksBookNamed('4', 'Good to Great'));
    $repo->save(listBooksBookNamed('5', 'alpha'));

    $titles = array_map(fn (Book $b) => $b->title()->toString(), (new ListBooks($repo))->execute(Status::OnShelf));

    expect($titles)->toBe(['alpha', 'Good to Great', 'Rich Dad Poor Dad', 'Secrets of Closing the Sale', 'the Checklist Manifesto']);
});

it('orders titles made only of digits as text, not as numbers', function () {
    $repo = new InMemoryBookRepository;
    $repo->save(listBooksBookNamed('1', '9'));
    $repo->save(listBooksBookNamed('2', '10'));

    $titles = array_map(fn (Book $b) => $b->title()->toString(), (new ListBooks($repo))->execute(Status::OnShelf));

    expect($titles)->toBe(['10', '9']);
});

it('leaves wanted books out', function () {
    $repo = new InMemoryBookRepository;
    $repo->save(listBooksBookNamed('1', 'Dune'));
    $repo->save(listBooksBookNamed('2', 'Emma', Status::Wanted));

    $titles = array_map(fn (Book $b) => $b->title()->toString(), (new ListBooks($repo))->execute(Status::OnShelf));

    expect($titles)->toBe(['Dune']);
});

it('lists two books that share a title', function () {
    $repo = new InMemoryBookRepository;
    $repo->save(listBooksBookNamed('1', 'Dune'));
    $repo->save(listBooksBookNamed('2', 'Dune'));

    expect((new ListBooks($repo))->execute(Status::OnShelf))->toHaveCount(2);
});

it('orders books that share a title by id, whatever order they were saved in', function () {
    $repo = new InMemoryBookRepository;
    $repo->save(listBooksBookNamed('2', 'Dune'));
    $repo->save(listBooksBookNamed('1', 'Dune'));

    $ids = array_map(fn (Book $b) => $b->id()->toString(), (new ListBooks($repo))->execute(Status::OnShelf));

    expect($ids)->toBe(['00000000-0000-7000-8000-000000000001', '00000000-0000-7000-8000-000000000002']);
});

it('lists the wishlist without the shelf', function () {
    $repo = new InMemoryBookRepository;
    $repo->save(listBooksBookNamed('1', 'Dune'));
    $repo->save(listBooksBookNamed('2', 'Emma', Status::Wanted));
    $repo->save(listBooksBookNamed('3', 'Archer', Status::Wanted));

    $titles = array_map(fn (Book $b) => $b->title()->toString(), (new ListBooks($repo))->execute(Status::Wanted));

    expect($titles)->toBe(['Archer', 'Emma']);
});

it('narrows by a filter', function () {
    $repo = new InMemoryBookRepository;
    $dune = listBooksBookNamed('1', 'Dune');
    $dune->creditAuthors(Author::fromString('Frank Herbert'));
    $repo->save($dune);
    $repo->save(listBooksBookNamed('2', 'Emma'));

    $found = (new ListBooks($repo))->execute(Status::OnShelf, new BookFilter(text: 'herbert'));

    expect(array_map(fn (Book $b) => $b->title()->toString(), $found))->toBe(['Dune']);
});

it('lists nothing when nothing matches', function () {
    $repo = new InMemoryBookRepository;
    $repo->save(listBooksBookNamed('1', 'Dune'));

    expect((new ListBooks($repo))->execute(Status::OnShelf, new BookFilter(text: 'zzz')))->toBe([]);
});
