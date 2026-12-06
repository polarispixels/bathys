<?php

declare(strict_types=1);

use Bathys\Domain\Book\Depth;

it('has six levels, 0 to 5', fn () => expect(array_map(fn (Depth $depth) => $depth->value, Depth::cases()))->toBe([0, 1, 2, 3, 4, 5]));

it('names each level in the spec\'s words', fn (Depth $depth, string $label) => expect($depth->label())->toBe($label))->with([
    [Depth::NotYetRead, 'Not yet read'],
    [Depth::Skimmed, 'Inspected: skim'],
    [Depth::ReadSuperficially, 'Inspected: superficial read'],
    [Depth::ReadPartAnalytically, 'Analytical (partial)'],
    [Depth::ReadAnalytically, 'Analytical (complete)'],
    [Depth::ReadSyntopically, 'Syntopical'],
]);

it('describes each level', function () {
    expect(Depth::Skimmed->description())->toBe("Adler's systematic skim: title, preface, contents, index, a few key chapters, the last pages");

    foreach (Depth::cases() as $depth) {
        expect($depth->description())->not->toBe('');
    }
});

it('has no level 7', function () {
    expect(Depth::tryFrom(7))->toBeNull();
    Depth::from(7);
})->throws(ValueError::class);
