<?php

declare(strict_types=1);

namespace Bathys\Domain\Book;

use Bathys\Domain\InvalidText;

/**
 * A few plain sentences about what a book is about. Unlike a title it may span
 * lines, so it does not go through Text::normalize (which collapses line
 * breaks). It is text, never markup: whatever shows it must show it as text.
 */
final readonly class Summary
{
    public const MAX_LENGTH = 2000;

    private function __construct(private string $value) {}

    public static function fromString(string $text): self
    {
        // Check first: the regex calls below return null on invalid bytes.
        if (! mb_check_encoding($text, 'UTF-8')) {
            throw InvalidText::notUtf8();
        }

        $trimmed = preg_replace('/^\s+|\s+$/u', '', $text) ?? '';

        // A line break is the one control character a summary may hold. Tabs,
        // carriage returns, and bidi controls are refused.
        if (preg_match('/[^\P{Cc}\n]|[\x{202A}-\x{202E}\x{2066}-\x{2069}]/u', $trimmed) === 1) {
            throw InvalidSummary::controlCharacters();
        }

        $normalized = \Normalizer::normalize($trimmed, \Normalizer::FORM_C);
        $normalized = $normalized === false ? '' : $normalized;

        if ($normalized === '') {
            throw InvalidSummary::blank();
        }

        if (mb_strlen($normalized, 'UTF-8') > self::MAX_LENGTH) {
            throw InvalidSummary::tooLong(self::MAX_LENGTH);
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
