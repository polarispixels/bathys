<?php

declare(strict_types=1);

use Bathys\Domain\Book\InvalidTitle;
use Bathys\Domain\Book\Title;
use Bathys\Domain\InvalidText;

it('keeps a title as typed after trimming and collapsing whitespace', fn () => expect(Title::fromString('  How to  Read a Book ')->toString())->toBe('How to Read a Book'));
it('treats a non-breaking space as whitespace', fn () => expect(Title::fromString("How to\u{00A0}Read")->toString())->toBe('How to Read'));
it('normalizes composed and decomposed accents to the same title', fn () => expect(Title::fromString("\u{00C9}conomie")->equals(Title::fromString("E\u{0301}conomie")))->toBeTrue());
it('rejects a blank title', fn (string $blank) => Title::fromString($blank))->with(['', '   ', "\u{00A0}\u{00A0}"])->throws(InvalidTitle::class);
it('compares titles exactly after normalization', fn () => expect(Title::fromString('Good to Great')->equals(Title::fromString('good to great')))->toBeFalse());
it('accepts a title of "0" as a real title', fn () => expect(Title::fromString('0')->toString())->toBe('0'));
it('rejects control characters', fn (string $bad) => Title::fromString($bad))->with(["a\0b", "a\u{202E}b", "a\u{2067}b"])->throws(InvalidText::class);
it('treats a tab inside a title as whitespace', fn () => expect(Title::fromString("How to\tRead")->toString())->toBe('How to Read'));
it('accepts a title of 500 characters, counting characters not bytes', fn () => expect(Title::fromString(str_repeat('é', 500))->toString())->toBe(str_repeat('é', 500)));
it('rejects a title of 501 characters', fn () => Title::fromString(str_repeat('é', 501)))->throws(InvalidTitle::class, '500');
it('says so when text is not valid UTF-8', function () {
    try {
        Title::fromString("Dune\xFF");
        $this->fail('Expected InvalidText.');
    } catch (InvalidText $e) {
        expect($e->getMessage())->not->toContain('blank')->and($e->getMessage())->toContain('UTF-8');
    }
});

it('gives one match key to titles that differ only in case, curly quotes, or spacing', function () {
    $key = Title::matchKey("Don't Make Me Think");

    expect(Title::matchKey("  DON\u{2019}T  make\tme\u{00A0}think "))->toBe($key)
        ->and(Title::matchKey("\u{201C}Quoted\u{201D} \u{2018}Title\u{2019}"))->toBe(Title::matchKey('"quoted" \'title\''))
        ->and(Title::matchKey('Deep Work'))->not->toBe($key);
});
