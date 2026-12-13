<?php

declare(strict_types=1);

namespace Bathys\Domain\Book;

use Bathys\Domain\NotesText;

/**
 * Long-form reading notes on a book, in Markdown: the study guide Ryan and
 * Claude write for it (spec decision 32). Unlike a summary it is markup, but
 * the domain only stores the text; turning it into safe HTML is the web
 * adapter's job.
 */
final readonly class ReadingNotes
{
    public const MAX_LENGTH = 50000;

    private function __construct(private string $value) {}

    public static function fromString(string $text): self
    {
        $trimmed = NotesText::trimmed($text);

        if (NotesText::hasControlCharacters($trimmed)) {
            throw InvalidReadingNotes::controlCharacters();
        }

        $normalized = NotesText::composed($trimmed);

        if ($normalized === '') {
            throw InvalidReadingNotes::blank();
        }

        if (mb_strlen($normalized, 'UTF-8') > self::MAX_LENGTH) {
            throw InvalidReadingNotes::tooLong(self::MAX_LENGTH);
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
