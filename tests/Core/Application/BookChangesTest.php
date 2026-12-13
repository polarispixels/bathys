<?php

declare(strict_types=1);

use Bathys\Application\BookChanges;
use Bathys\Domain\Book\Isbn;
use Bathys\Domain\Book\Title;

it('starts empty', function () {
    expect(BookChanges::none()->isEmpty())->toBeTrue();
});

it('is not empty once anything is set, even a value that clears', function () {
    expect(BookChanges::none()->withTitle(Title::fromString('X'))->isEmpty())->toBeFalse()
        ->and(BookChanges::none()->withIsbn(null)->isEmpty())->toBeFalse()
        ->and(BookChanges::none()->withCoverUrl(null)->isEmpty())->toBeFalse()
        ->and(BookChanges::none()->withCategories([])->isEmpty())->toBeFalse();
});

it('does not change the instance it was called on', function () {
    $none = BookChanges::none();
    $none->withIsbn(Isbn::fromString('9780306406157'));

    expect($none->isEmpty())->toBeTrue();
});

it('tells an ISBN sent as null from one not sent', function () {
    $notSent = BookChanges::none();
    $cleared = BookChanges::none()->withIsbn(null);

    expect($notSent->changesIsbn())->toBeFalse()
        ->and($cleared->changesIsbn())->toBeTrue()
        ->and($cleared->isbn())->toBeNull();
});

it('tells a summary sent as null from one not sent', function () {
    $cleared = BookChanges::none()->withSummary(null);

    expect(BookChanges::none()->changesSummary())->toBeFalse()
        ->and($cleared->changesSummary())->toBeTrue()
        ->and($cleared->summary())->toBeNull()
        ->and($cleared->isEmpty())->toBeFalse();
});

it('tells reading notes sent as null from notes not sent', function () {
    $cleared = BookChanges::none()->withReadingNotes(null);

    expect(BookChanges::none()->changesReadingNotes())->toBeFalse()
        ->and($cleared->changesReadingNotes())->toBeTrue()
        ->and($cleared->readingNotes())->toBeNull()
        ->and($cleared->isEmpty())->toBeFalse();
});

it('tells inspectional notes sent as null from notes not sent', function () {
    $cleared = BookChanges::none()->withInspectionalNotes(null);

    expect(BookChanges::none()->changesInspectionalNotes())->toBeFalse()
        ->and($cleared->changesInspectionalNotes())->toBeTrue()
        ->and($cleared->inspectionalNotes())->toBeNull()
        ->and($cleared->isEmpty())->toBeFalse();
});
