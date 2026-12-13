<?php

declare(strict_types=1);

use App\Http\Web\BookTitles;
use App\Http\Web\ReadingNotesRenderer;
use Bathys\Domain\Book\Book;
use Bathys\Domain\Book\BookId;
use Bathys\Domain\Book\InspectionalNotes;
use Bathys\Domain\Book\ReadingNotes;
use Bathys\Domain\Book\Title;

const WALDEN_ID = '0199a000-0000-7000-8000-000000000001';

function titles(string ...$titles): BookTitles
{
    $books = [];
    foreach (array_values($titles) as $i => $title) {
        $id = sprintf('0199a000-0000-7000-8000-%012d', $i + 1);
        $books[] = Book::add(BookId::fromString($id), Title::fromString($title), new DateTimeImmutable);
    }

    return new BookTitles($books);
}

function renderNotes(string $markdown, ?BookTitles $titles = null): string
{
    return (new ReadingNotesRenderer)->render(InspectionalNotes::fromString($markdown), $titles ?? titles('Walden'));
}

it('links a catalog title to the book page in the same tab', function () {
    $html = renderNotes('Pairs with [[Walden]].');

    expect($html)->toContain('<a href="/books/'.WALDEN_ID.'">Walden</a>')
        ->not->toContain('target=')
        ->not->toContain('not in the library');
});

it('tags a title that is not in the catalog', function () {
    $html = renderNotes('See [[Emma]].');

    expect($html)->toContain('Emma <span class="not-in-library">not in the library</span>')
        ->not->toContain('<a ');
});

it('matches ignoring case, curly quotes, and spacing', function () {
    $titles = titles("Man's Search for Meaning");

    expect(renderNotes("[[  MAN\u{2019}S   search\tfor Meaning ]]", $titles))->toContain('<a href="/books/')
        ->and(renderNotes('[[man\'s search for meaning]]', $titles))->toContain('<a href="/books/');
});

it('escapes the title in both cases', function () {
    $missing = renderNotes('[[<script>alert(1)</script> & Co]]');
    $found = renderNotes('[[A <b> & B]]', titles('A <b> & B'));

    expect($missing)->not->toContain('<script')->toContain('&lt;script&gt;')->toContain('&amp; Co')
        ->and($found)->not->toContain('<b>')->toContain('A &lt;b&gt; &amp; B');
});

it('still strips raw HTML and unsafe links', function () {
    $html = renderNotes("<script>alert(1)</script>\n\n[bad](javascript:alert(1)) [[Walden]]");

    expect($html)->not->toContain('<script')->not->toContain('javascript:')->toContain('/books/'.WALDEN_ID);
});

it('works inside lists, bold text, and table cells', function () {
    $html = renderNotes("- one [[Walden]]\n\n**[[Walden]]**\n\n| Book |\n| --- |\n| [[Emma]] |");

    expect($html)->toContain('<li>one <a href="/books/'.WALDEN_ID.'">Walden</a></li>')
        ->toContain('<strong><a href="/books/'.WALDEN_ID.'">Walden</a></strong>')
        ->toContain('<td>Emma <span class="not-in-library">');
});

it('leaves brackets with a line break inside as text', function () {
    $html = renderNotes("[[Wal\nden]]");

    expect($html)->not->toContain('<a ')->not->toContain('not-in-library');
});

it('renders reading notes with no references unchanged', function () {
    expect((new ReadingNotesRenderer)->render(ReadingNotes::fromString('A **plain** note.')))->toBe("<p>A <strong>plain</strong> note.</p>\n");
});
