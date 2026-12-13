<?php

declare(strict_types=1);

use App\Models\BookRecord;
use Bathys\Application\AddBook;
use Bathys\Application\AddCategory;
use Bathys\Application\CategorizeBook;
use Bathys\Application\SetDepth;
use Bathys\Domain\Book\Author;
use Bathys\Domain\Book\CoverUrl;
use Bathys\Domain\Book\Depth;
use Bathys\Domain\Book\Isbn;
use Bathys\Domain\Book\Status;
use Bathys\Domain\Book\Title;
use Bathys\Domain\Category\CategoryName;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Inertia\Testing\AssertableInertia as Assert;
use Tests\Support\Contract;
use Tests\TestCase;

uses(TestCase::class, RefreshDatabase::class);

beforeEach(function () {
    // The seed migrations put Ryan's shelf in the table; these tests want it empty.
    BookRecord::query()->delete();
});

it('renders a full book with props in the contract shapes', function () {
    $book = app(AddBook::class)->execute(
        Title::fromString('Walden'),
        [Author::fromString('Henry David Thoreau')],
        Status::OnShelf,
        Isbn::fromString('9780691096100'),
        CoverUrl::fromString('https://covers.openlibrary.org/b/id/1-L.jpg'),
    )->book();
    $nature = app(AddCategory::class)->execute(CategoryName::fromString('Nature'));
    app(CategorizeBook::class)->execute($book->id(), $nature->id());
    app(SetDepth::class)->execute($book->id(), Depth::ReadAnalytically);

    $this->get('/books/'.$book->id()->toString())->assertOk()->assertInertia(function (Assert $page) use ($book) {
        $page->component('book')
            ->where('book.data.id', $book->id()->toString())
            ->where('book.data.attributes.title', 'Walden')
            ->where('book.data.attributes.isbn', '9780691096100')
            ->where('depthLevel.data.attributes.value', Depth::ReadAnalytically->value)
            ->where('depthLevel.data.attributes.label', Depth::ReadAnalytically->label())
            ->has('categories.data', 1)
            ->where('categories.data.0.attributes.name', 'Nature');

        $props = $page->toArray()['props'];
        Contract::assertMatchesSchema($props['book'], 'BookDocument');
        Contract::assertMatchesSchema($props['categories'], 'CategoryCollection');
        Contract::assertMatchesSchema($props['depthLevel']['data'], 'DepthLevelResource');
    });
});

it('passes all six depth levels in order, in the contract shape', function () {
    $book = app(AddBook::class)->execute(Title::fromString('Walden'))->book();

    $this->get('/books/'.$book->id()->toString())->assertOk()->assertInertia(function (Assert $page) {
        $page->has('depthLevels.data', 6);

        $levels = $page->toArray()['props']['depthLevels'];
        expect(array_map(fn (array $level): int => $level['attributes']['value'], $levels['data']))->toBe([0, 1, 2, 3, 4, 5]);
        Contract::assertMatchesSchema($levels, 'DepthLevelCollection');
    });
});

it('passes only the categories the book is in, by name', function () {
    $book = app(AddBook::class)->execute(Title::fromString('Walden'))->book();
    $add = app(AddCategory::class);
    $zoology = $add->execute(CategoryName::fromString('Zoology'));
    $nature = $add->execute(CategoryName::fromString('Nature'));
    $add->execute(CategoryName::fromString('Economics'));
    app(CategorizeBook::class)->execute($book->id(), $zoology->id());
    app(CategorizeBook::class)->execute($book->id(), $nature->id());

    $this->get('/books/'.$book->id()->toString())->assertInertia(fn (Assert $page) => $page
        ->has('categories.data', 2)
        ->where('categories.data.0.attributes.name', 'Nature')
        ->where('categories.data.1.attributes.name', 'Zoology'));
});

it('renders a book that has only a title', function () {
    $book = app(AddBook::class)->execute(Title::fromString('Walden'))->book();

    $this->get('/books/'.$book->id()->toString())->assertOk()->assertInertia(fn (Assert $page) => $page
        ->component('book')
        ->where('book.data.attributes.isbn', null)
        ->where('book.data.attributes.coverUrl', null)
        ->where('book.data.attributes.authors', [])
        ->where('book.data.attributes.depth', 0)
        ->where('book.data.attributes.summary', null)
        ->where('book.data.attributes.readingNotes', null)
        ->where('readingNotesHtml', null)
        ->where('inspectionalNotesHtml', null)
        ->where('depthLevel.data.attributes.value', 0)
        ->has('categories.data', 0));
});

it('passes the summary as plain text, markup and all, in the contract shape', function () {
    $book = app(AddBook::class)->execute(Title::fromString('Walden'))->book();
    $text = "A year at the pond.\nUses <b>bold</b> & \"quotes\".";
    DB::table('books')->where('id', $book->id()->toString())->update(['summary' => $text]);

    $this->get('/books/'.$book->id()->toString())->assertOk()->assertInertia(function (Assert $page) use ($text) {
        $page->where('book.data.attributes.summary', $text);

        Contract::assertMatchesSchema($page->toArray()['props']['book'], 'BookDocument');
    });
});

it('passes the reading notes as Markdown and as safe HTML', function () {
    $book = app(AddBook::class)->execute(Title::fromString('Walden'))->book();
    $markdown = "## Unity\n\nA year at the **pond**.\n\n| Term | Meaning |\n| --- | --- |\n| Pond | Walden |\n\n<script>alert(1)</script>\n\n[bad](javascript:alert(1)) [good](https://example.com)";
    DB::table('books')->where('id', $book->id()->toString())->update(['reading_notes' => $markdown]);

    $this->get('/books/'.$book->id()->toString())->assertOk()->assertInertia(function (Assert $page) use ($markdown) {
        $page->where('book.data.attributes.readingNotes', $markdown);
        Contract::assertMatchesSchema($page->toArray()['props']['book'], 'BookDocument');

        $html = $page->toArray()['props']['readingNotesHtml'];
        expect($html)->toContain('<h2>Unity</h2>')
            ->toContain('<strong>pond</strong>')
            ->toContain('<table>')
            ->toContain('href="https://example.com"')
            ->toContain('target="_blank"')
            ->not->toContain('<script')
            ->not->toContain('javascript:');
    });
});

it('turns [[Title]] in either kind of notes into a link or a tag', function () {
    $book = app(AddBook::class)->execute(Title::fromString('Walden'))->book();
    $wanted = app(AddBook::class)->execute(Title::fromString('Emma'), [], Status::Wanted)->book();
    DB::table('books')->where('id', $book->id()->toString())->update([
        'inspectional_notes' => "### Pairs with\n\n- **[[emma]]**, by Jane Austen\n- [[Unknown Book]]",
        'reading_notes' => 'Compare [[Walden]] and [[Missing]].',
    ]);

    $this->get('/books/'.$book->id()->toString())->assertOk()->assertInertia(function (Assert $page) use ($book, $wanted) {
        $props = $page->toArray()['props'];

        expect($props['inspectionalNotesHtml'])
            ->toContain('<a href="/books/'.$wanted->id()->toString().'">emma</a>')
            ->toContain('Unknown Book <span class="not-in-library">not in the library</span>')
            ->and($props['readingNotesHtml'])
            ->toContain('<a href="/books/'.$book->id()->toString().'">Walden</a>')
            ->toContain('Missing <span class="not-in-library">');
        Contract::assertMatchesSchema($props['book'], 'BookDocument');
    });
});

it('renders a wanted book', function () {
    $book = app(AddBook::class)->execute(Title::fromString('Emma'), [], Status::Wanted)->book();

    $this->get('/books/'.$book->id()->toString())->assertOk()->assertInertia(fn (Assert $page) => $page
        ->where('book.data.attributes.status', 'wanted'));
});

it('answers 404 for an unknown id', function () {
    $this->get('/books/0199a000-0000-7000-8000-000000000001')->assertNotFound();
});

it('answers 404 for a malformed id', function () {
    $this->get('/books/not-a-uuid')->assertNotFound();
});

it('rate limits the book page', function () {
    $book = app(AddBook::class)->execute(Title::fromString('Walden'))->book();

    $this->get('/books/'.$book->id()->toString())->assertHeader('X-RateLimit-Limit', '60');
});
