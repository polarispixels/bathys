<?php

declare(strict_types=1);

use Bathys\Domain\Book\InvalidReadingNotes;
use Bathys\Domain\Book\ReadingNotes;

it('trims reading notes', fn () => expect(ReadingNotes::fromString("\n## Unity\n\nA book about depth.\n\n")->toString())->toBe("## Unity\n\nA book about depth."));
it('refuses empty reading notes', fn (string $blank) => ReadingNotes::fromString($blank))->with(['', '   ', "\n\n", "\u{00A0}"])->throws(InvalidReadingNotes::class);
it('accepts 50000 characters, counting characters not bytes', fn () => expect(mb_strlen(ReadingNotes::fromString(str_repeat('é', 50000))->toString()))->toBe(50000));
it('refuses 50001 characters', fn () => ReadingNotes::fromString(str_repeat('é', 50001)))->throws(InvalidReadingNotes::class, '50000');
it('refuses a control character', fn (string $bad) => ReadingNotes::fromString($bad))->with(["a\0b", "a\rb", "a\u{202E}b"])->throws(InvalidReadingNotes::class);
it('keeps line breaks and tabs, and turns CRLF into a line break', fn () => expect(ReadingNotes::fromString("One\r\n\tTwo")->toString())->toBe("One\n\tTwo"));
it('keeps markdown unchanged', fn () => expect(ReadingNotes::fromString('| a | b |')->toString())->toBe('| a | b |'));
