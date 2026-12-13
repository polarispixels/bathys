<?php

declare(strict_types=1);

namespace Bathys\Domain\Book;

use Bathys\Domain\InvalidText;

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
        // Check first: the regex calls below return null on invalid bytes.
        if (! mb_check_encoding($text, 'UTF-8')) {
            throw InvalidText::notUtf8();
        }

        // Notes are often pasted from Windows, so CRLF line endings become plain line breaks.
        $text = str_replace("\r\n", "\n", $text);
        $trimmed = preg_replace('/^\s+|\s+$/u', '', $text) ?? '';

        // Line breaks and tabs are the only control characters allowed. Bidi
        // controls are refused, because they can make text read differently
        // from how it is stored.
        if (preg_match('/[^\P{Cc}\n\t]|[\x{202A}-\x{202E}\x{2066}-\x{2069}]/u', $trimmed) === 1) {
            throw InvalidInspectionalNotes::controlCharacters();
        }

        $normalized = \Normalizer::normalize($trimmed, \Normalizer::FORM_C);
        $normalized = $normalized === false ? '' : $normalized;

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
