<?php

declare(strict_types=1);

namespace Bathys\Domain\Book;

use Bathys\Domain\NotesText;

/**
 * Inspectional notes on a book, in Markdown: what an inspectional read tells
 * you, drafted by Claude for every book (spec decision 35). The text rules
 * match ReadingNotes; the limit is smaller. The domain only stores the text;
 * turning it into safe HTML is the web adapter's job.
 */
final readonly class InspectionalNotes
{
    public const MAX_LENGTH = 10000;

    private function __construct(private string $value) {}

    public static function fromString(string $text): self
    {
        $trimmed = NotesText::trimmed($text);

        if (NotesText::hasControlCharacters($trimmed)) {
            throw InvalidInspectionalNotes::controlCharacters();
        }

        $normalized = NotesText::composed($trimmed);

        if ($normalized === '') {
            throw InvalidInspectionalNotes::blank();
        }

        if (mb_strlen($normalized, 'UTF-8') > self::MAX_LENGTH) {
            throw InvalidInspectionalNotes::tooLong(self::MAX_LENGTH);
        }

        return new self($normalized);
    }

    public function toString(): string
    {
        return $this->value;
    }

    public function equals(self $other): bool
    {
        return $this->value === $other->value;
    }
}
