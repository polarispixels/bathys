<?php

declare(strict_types=1);

use Bathys\Domain\Book\InvalidSummary;
use Bathys\Domain\Book\Summary;

it('trims a summary', fn () => expect(Summary::fromString("  A book about depth.\n")->toString())->toBe('A book about depth.'));
it('refuses an empty summary', fn (string $blank) => Summary::fromString($blank))->with(['', '   ', "\n\n", "\u{00A0}"])->throws(InvalidSummary::class);
it('accepts 2000 characters, counting characters not bytes', fn () => expect(Summary::fromString(str_repeat('é', 2000))->toString())->toBe(str_repeat('é', 2000)));
it('refuses 2001 characters', fn () => Summary::fromString(str_repeat('é', 2001)))->throws(InvalidSummary::class, '2000');
it('refuses a control character', fn (string $bad) => Summary::fromString($bad))->with(["a\0b", "a\tb", "a\rb", "a\u{202E}b"])->throws(InvalidSummary::class);
it('keeps a line break', fn () => expect(Summary::fromString("First.\nSecond.")->toString())->toBe("First.\nSecond."));
it('keeps markup unchanged, because it is only ever shown as text', fn () => expect(Summary::fromString('Uses <b>bold</b> & "quotes".')->toString())->toBe('Uses <b>bold</b> & "quotes".'));
it('compares summaries by their text', fn () => expect(Summary::fromString('One.')->equals(Summary::fromString(' One. ')))->toBeTrue());
