<?php

declare(strict_types=1);

namespace Bathys\Domain;

/**
 * The text checks that long-form notes share, so ReadingNotes and
 * InspectionalNotes cannot drift apart. Each note class keeps its own limit
 * and its own exception type; only the character rules live here.
 *
 * @internal for the notes value objects in Bathys\Domain\Book
 */
final class NotesText
{
    /**
     * UTF-8 checked, CRLF turned into plain line breaks (notes are often pasted
     * from Windows), and surrounding whitespace removed.
     *
     * @throws InvalidText when the text is not valid UTF-8
     */
    public static function trimmed(string $text): string
    {
        // Check first: the regex calls below return null on invalid bytes.
        if (! mb_check_encoding($text, 'UTF-8')) {
            throw InvalidText::notUtf8();
        }

        return preg_replace('/^\s+|\s+$/u', '', str_replace("\r\n", "\n", $text)) ?? '';
    }

    /**
     * Line breaks and tabs are the only control characters allowed. Bidi
     * controls are refused too, because they can make text read differently
     * from how it is stored.
     */
    public static function hasControlCharacters(string $text): bool
    {
        return preg_match('/[^\P{Cc}\n\t]|[\x{202A}-\x{202E}\x{2066}-\x{2069}]/u', $text) === 1;
    }

    /** NFC, so a composed and a decomposed accent are the same letter. Empty when normalizing fails. */
    public static function composed(string $text): string
    {
        $normalized = \Normalizer::normalize($text, \Normalizer::FORM_C);

        return $normalized === false ? '' : $normalized;
    }
}
