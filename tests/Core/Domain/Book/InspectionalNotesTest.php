<?php

declare(strict_types=1);

use Bathys\Domain\Book\InspectionalNotes;
use Bathys\Domain\Book\InvalidInspectionalNotes;

it('trims inspectional notes', fn () => expect(InspectionalNotes::fromString("\n## Unity\n\nA book about depth.\n\n")->toString())->toBe("## Unity\n\nA book about depth."));
it('refuses empty inspectional notes', fn (string $blank) => InspectionalNotes::fromString($blank))->with(['', '   ', "\n\n", "\u{00A0}"])->throws(InvalidInspectionalNotes::class);
it('accepts 10000 characters, counting characters not bytes', fn () => expect(mb_strlen(InspectionalNotes::fromString(str_repeat('é', 10000))->toString()))->toBe(10000));
it('refuses 10001 characters', fn () => InspectionalNotes::fromString(str_repeat('é', 10001)))->throws(InvalidInspectionalNotes::class, '10000');
it('refuses a control character', fn (string $bad) => InspectionalNotes::fromString($bad))->with(["a\0b", "a\rb", "a\u{202E}b"])->throws(InvalidInspectionalNotes::class);
it('keeps line breaks and tabs, and turns CRLF into a line break', fn () => expect(InspectionalNotes::fromString("One\r\n\tTwo")->toString())->toBe("One\n\tTwo"));
it('keeps markdown unchanged', fn () => expect(InspectionalNotes::fromString('| a | b |')->toString())->toBe('| a | b |'));
