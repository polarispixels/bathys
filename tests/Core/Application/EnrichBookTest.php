<?php

declare(strict_types=1);

use Bathys\Application\EnrichBook;
use Bathys\Domain\Book\Author;
use Bathys\Domain\Book\Book;
use Bathys\Domain\Book\BookId;
use Bathys\Domain\Book\CoverUrl;
use Bathys\Domain\Book\InspectionalNotes;
use Bathys\Domain\Book\Isbn;
use Bathys\Domain\Book\Summary;
use Bathys\Domain\Book\Title;
use Bathys\Domain\Category\Category;
use Bathys\Domain\Category\CategoryId;
use Bathys\Domain\Category\CategoryName;
use Bathys\Ports\BookDescription;
use Bathys\Ports\BookRepository;
use Bathys\Ports\FoundCover;
use Bathys\Ports\LibraryBook;
use Tests\Doubles\FakeBookDescriber;
use Tests\Doubles\FakeCoverLibrary;
use Tests\Doubles\InMemoryBookRepository;
use Tests\Doubles\InMemoryCategoryRepository;

const ENRICH_ID = '00000000-0000-7000-8000-000000000001';

/** @param list<string> $categoryNames */
function enrichSetup(Book $book, ?FoundCover $cover, ?BookDescription $description, array $categoryNames = ['Business', 'Leadership', 'History']): array
{
    $books = new InMemoryBookRepository;
    $books->save($book);
    $categories = new InMemoryCategoryRepository;
    foreach ($categoryNames as $i => $name) {
        $categories->save(new Category(CategoryId::fromString(sprintf('00000000-0000-7000-8000-0000000001%02d', $i)), CategoryName::fromString($name)));
    }
    $covers = new FakeCoverLibrary($cover);
    $describer = new FakeBookDescriber($description);

    return [new EnrichBook($books, $categories, $covers, $describer), $books, $categories, $covers, $describer];
}

function bareBook(): Book
{
    return Book::add(BookId::fromString(ENRICH_ID), Title::fromString('Good to Great'), new DateTimeImmutable('2026-11-07T15:04:05+00:00'));
}

function foundCover(): FoundCover
{
    return new FoundCover(CoverUrl::fromString('https://example.com/c.jpg'), Isbn::fromString('9780306406157'));
}

it('fills an empty cover, ISBN, summary, and categories', function () {
    [$enrich, $books] = enrichSetup(
        bareBook(),
        foundCover(),
        new BookDescription(Summary::fromString('A study of companies.'), ['business', ' LEADERSHIP '], InspectionalNotes::fromString('### The one thing')),
    );

    $enrich->execute(BookId::fromString(ENRICH_ID));

    $book = $books->find(BookId::fromString(ENRICH_ID));
    expect($book->coverUrl()->toString())->toBe('https://example.com/c.jpg')
        ->and($book->isbn()->toString())->toBe('9780306406157')
        ->and($book->summary()->toString())->toBe('A study of companies.')
        ->and($book->categoryIds())->toHaveCount(2)
        ->and($book->inspectionalNotes()->toString())->toBe('### The one thing');
});

it('does not overwrite a cover, ISBN, summary, or categories already set', function () {
    $book = bareBook();
    $book->changeCover(CoverUrl::fromString('https://example.com/mine.jpg'));
    $book->assignIsbn(Isbn::fromString('9780306406157'));
    $book->summarize(Summary::fromString('Mine.'));
    $book->categorize(CategoryId::fromString('00000000-0000-7000-8000-000000000199'));
    $book->writeInspectionalNotes(InspectionalNotes::fromString('Mine.'));
    [$enrich, $books, , $covers, $describer] = enrichSetup(
        $book,
        new FoundCover(CoverUrl::fromString('https://example.com/other.jpg'), Isbn::fromString('9780306406157')),
        new BookDescription(Summary::fromString('Other.'), ['Business'], InspectionalNotes::fromString('Other.')),
    );

    $enrich->execute($book->id());

    $saved = $books->find($book->id());
    expect($saved->coverUrl()->toString())->toBe('https://example.com/mine.jpg')
        ->and($saved->summary()->toString())->toBe('Mine.')
        ->and($saved->categoryIds())->toHaveCount(1)
        ->and($saved->inspectionalNotes()->toString())->toBe('Mine.')
        ->and($covers->calls)->toBe(0)
        ->and($describer->calls)->toBe(0);
});

it('ignores unknown category names, drops repeats, and keeps at most two', function () {
    [$enrich, $books, $categories, , $describer] = enrichSetup(
        bareBook(),
        null,
        new BookDescription(null, ['Nonsense', 'business', 'Business', 'History', 'Leadership']),
    );

    $enrich->execute(BookId::fromString(ENRICH_ID));

    $book = $books->find(BookId::fromString(ENRICH_ID));
    expect($book->categoryIds())->toHaveCount(2)
        ->and($categories->all())->toHaveCount(3)
        ->and($describer->offeredNames)->toContain('Business', 'Leadership', 'History');
});

it('skips an ISBN another book already holds, but still fills the cover', function () {
    $other = Book::add(BookId::fromString('00000000-0000-7000-8000-000000000002'), Title::fromString('Other'), new DateTimeImmutable('2026-11-07T15:04:05+00:00'));
    $other->assignIsbn(Isbn::fromString('9780306406157'));
    [$enrich, $books] = enrichSetup(bareBook(), foundCover(), null);
    $books->save($other);

    $enrich->execute(BookId::fromString(ENRICH_ID));

    $book = $books->find(BookId::fromString(ENRICH_ID));
    expect($book->isbn())->toBeNull()
        ->and($book->coverUrl()->toString())->toBe('https://example.com/c.jpg');
});

it('does not save when the ports find nothing', function () {
    $books = new class implements BookRepository
    {
        public int $saves = 0;

        private InMemoryBookRepository $inner;

        public function __construct()
        {
            $this->inner = new InMemoryBookRepository;
        }

        public function save(Book $book): void
        {
            $this->saves++;
            $this->inner->save($book);
        }

        public function find(BookId $id): ?Book
        {
            return $this->inner->find($id);
        }

        public function remove(BookId $id): void
        {
            $this->inner->remove($id);
        }

        public function all(): array
        {
            return $this->inner->all();
        }
    };
    $books->save(bareBook());
    $books->saves = 0;
    $enrich = new EnrichBook($books, new InMemoryCategoryRepository, new FakeCoverLibrary(null), new FakeBookDescriber(null));

    $enrich->execute(BookId::fromString(ENRICH_ID));

    expect($books->saves)->toBe(0);
});

it('does nothing for a book that does not exist', function () {
    [$enrich, $books, , $covers, $describer] = enrichSetup(bareBook(), foundCover(), null);

    $enrich->execute(BookId::fromString('00000000-0000-7000-8000-000000000042'));

    expect($covers->calls)->toBe(0)->and($describer->calls)->toBe(0);
});

it('does not bring back a book removed during the slow lookups', function () {
    $books = new InMemoryBookRepository;
    $books->save(bareBook());
    $covers = new FakeCoverLibrary(foundCover(), fn () => $books->remove(BookId::fromString(ENRICH_ID)));
    $enrich = new EnrichBook($books, new InMemoryCategoryRepository, $covers, new FakeBookDescriber(null));

    $enrich->execute(BookId::fromString(ENRICH_ID));

    expect($books->find(BookId::fromString(ENRICH_ID)))->toBeNull();
});

it('keeps a summary and categories set while the lookups were running', function () {
    $books = new InMemoryBookRepository;
    $books->save(bareBook());
    $categories = new InMemoryCategoryRepository;
    $categories->save(new Category(CategoryId::fromString('00000000-0000-7000-8000-000000000100'), CategoryName::fromString('Business')));
    $mine = CategoryId::fromString('00000000-0000-7000-8000-000000000199');
    $describer = new FakeBookDescriber(
        new BookDescription(Summary::fromString('Generated.'), ['Business']),
        function () use ($books, $mine) {
            $book = $books->find(BookId::fromString(ENRICH_ID));
            $book->summarize(Summary::fromString('Mine.'));
            $book->categorize($mine);
            $books->save($book);
        },
    );
    $enrich = new EnrichBook($books, $categories, new FakeCoverLibrary(foundCover()), $describer);

    $enrich->execute(BookId::fromString(ENRICH_ID));

    $book = $books->find(BookId::fromString(ENRICH_ID));
    expect($book->summary()->toString())->toBe('Mine.')
        ->and($book->categoryIds())->toEqual([$mine])
        ->and($book->coverUrl()->toString())->toBe('https://example.com/c.jpg');
});

it('keeps a cover set during the lookups and checks the ISBN against the current catalog', function () {
    $books = new InMemoryBookRepository;
    $books->save(bareBook());
    $covers = new FakeCoverLibrary(foundCover(), function () use ($books) {
        $book = $books->find(BookId::fromString(ENRICH_ID));
        $book->changeCover(CoverUrl::fromString('https://example.com/mine.jpg'));
        $books->save($book);
        $other = Book::add(BookId::fromString('00000000-0000-7000-8000-000000000002'), Title::fromString('Other'), new DateTimeImmutable('2026-11-07T15:04:05+00:00'));
        $other->assignIsbn(Isbn::fromString('9780306406157'));
        $books->save($other);
    });
    $enrich = new EnrichBook($books, new InMemoryCategoryRepository, $covers, new FakeBookDescriber(null));

    $enrich->execute(BookId::fromString(ENRICH_ID));

    $book = $books->find(BookId::fromString(ENRICH_ID));
    expect($book->coverUrl()->toString())->toBe('https://example.com/mine.jpg')
        ->and($book->isbn())->toBeNull();
});

it('asks for the ISBN only when the book already has a cover', function () {
    $book = bareBook();
    $book->changeCover(CoverUrl::fromString('https://example.com/mine.jpg'));
    [$enrich, $books, , $covers] = enrichSetup($book, new FoundCover(null, Isbn::fromString('9780306406157')), null);

    $enrich->execute($book->id());

    expect($covers->lastWantCover)->toBeFalse()
        ->and($books->find($book->id())->isbn()->toString())->toBe('9780306406157')
        ->and($books->find($book->id())->coverUrl()->toString())->toBe('https://example.com/mine.jpg');
});

it('asks for the cover when the book has none', function () {
    [$enrich, , , $covers] = enrichSetup(bareBook(), null, null);

    $enrich->execute(BookId::fromString(ENRICH_ID));

    expect($covers->lastWantCover)->toBeTrue();
});

it('uses the cover of the ISBN\'s edition and never the search when the book has an ISBN', function () {
    $book = bareBook();
    $book->assignIsbn(Isbn::fromString('9780306406157'));
    $books = new InMemoryBookRepository;
    $books->save($book);
    $covers = new FakeCoverLibrary(foundCover(), isbnCover: CoverUrl::fromString('https://bathys.test/storage/covers/edition.jpg'));

    (new EnrichBook($books, new InMemoryCategoryRepository, $covers, new FakeBookDescriber(null)))->execute($book->id());

    expect($books->find($book->id())->coverUrl()->toString())->toBe('https://bathys.test/storage/covers/edition.jpg')
        ->and($covers->lastIsbnAsked->toString())->toBe('9780306406157')
        ->and($covers->calls)->toBe(0);
});

it('leaves the cover empty, without searching, when the ISBN\'s edition has no cover', function () {
    $book = bareBook();
    $book->assignIsbn(Isbn::fromString('9780306406157'));
    $books = new InMemoryBookRepository;
    $books->save($book);
    $covers = new FakeCoverLibrary(foundCover(), isbnCover: null);

    (new EnrichBook($books, new InMemoryCategoryRepository, $covers, new FakeBookDescriber(null)))->execute($book->id());

    expect($books->find($book->id())->coverUrl())->toBeNull()
        ->and($covers->isbnCalls)->toBe(1)
        ->and($covers->calls)->toBe(0);
});

it('asks the describer when only the inspectional notes are missing, and keeps the rest', function () {
    $book = bareBook();
    $book->summarize(Summary::fromString('Mine.'));
    $book->categorize(CategoryId::fromString('00000000-0000-7000-8000-000000000199'));
    [$enrich, $books, , , $describer] = enrichSetup(
        $book,
        null,
        new BookDescription(Summary::fromString('Other.'), ['Business'], InspectionalNotes::fromString('Fresh notes.')),
    );

    $enrich->execute($book->id());

    $saved = $books->find($book->id());
    expect($describer->calls)->toBe(1)
        ->and($saved->inspectionalNotes()->toString())->toBe('Fresh notes.')
        ->and($saved->summary()->toString())->toBe('Mine.')
        ->and($saved->categoryIds())->toHaveCount(1);
});

it('keeps inspectional notes written while the lookups were running', function () {
    $books = new InMemoryBookRepository;
    $books->save(bareBook());
    $describer = new FakeBookDescriber(
        new BookDescription(null, [], InspectionalNotes::fromString('Generated.')),
        function () use ($books) {
            $book = $books->find(BookId::fromString(ENRICH_ID));
            $book->writeInspectionalNotes(InspectionalNotes::fromString('Mine.'));
            $books->save($book);
        },
    );

    (new EnrichBook($books, new InMemoryCategoryRepository, new FakeCoverLibrary(null), $describer))->execute(BookId::fromString(ENRICH_ID));

    expect($books->find(BookId::fromString(ENRICH_ID))->inspectionalNotes()->toString())->toBe('Mine.');
});

it('gives the describer the other books with their first author, never the book itself', function () {
    $withAuthor = Book::add(BookId::fromString('00000000-0000-7000-8000-000000000002'), Title::fromString('Atomic Habits'), new DateTimeImmutable('2026-11-07T15:04:05+00:00'));
    $withAuthor->creditAuthors(Author::fromString('James Clear'), Author::fromString('Someone Else'));
    $noAuthor = Book::add(BookId::fromString('00000000-0000-7000-8000-000000000003'), Title::fromString('Deep Work'), new DateTimeImmutable('2026-11-07T15:04:05+00:00'));
    [$enrich, $books, , , $describer] = enrichSetup(bareBook(), null, null);
    $books->save($withAuthor);
    $books->save($noAuthor);

    $enrich->execute(BookId::fromString(ENRICH_ID));

    $offered = array_map(fn (LibraryBook $b): string => $b->title->toString().' / '.($b->firstAuthor?->toString() ?? '-'), $describer->offeredLibrary);
    expect($offered)->toEqualCanonicalizing(['Atomic Habits / James Clear', 'Deep Work / -']);
});
