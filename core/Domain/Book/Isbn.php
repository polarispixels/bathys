<?php

declare(strict_types=1);

namespace Bathys\Domain\Book;

/**
 * An ISBN, as a value object: always held in its 13-digit form, with a check
 * digit that has been verified. A plain string would let a mistyped number
 * travel through the program, and would let the same book be entered twice as
 * an ISBN-10 and an ISBN-13. An ISBN-10 is converted on the way in, so both
 * spellings of one book compare equal.
 */
final readonly class Isbn
{
    private function __construct(private string $value) {}

    public static function fromString(string $isbn): self
    {
        // Remove whitespace, every kind of dash, the minus sign, and invisible
        // format characters (soft hyphen, zero-width space, byte order mark), so a
        // number pasted from a web page is accepted. A null result means the input
        // was not valid UTF-8.
        $digits = preg_replace('/[\s\p{Pd}\p{Cf}\x{2212}]+/u', '', $isbn);

        if ($digits === null) {
            throw InvalidIsbn::notAnIsbn($isbn);
        }

        if (preg_match('/\A\d{9}[\dXx]\z/', $digits) === 1 && self::isbn10CheckDigitHolds($digits)) {
            return new self(self::convertToIsbn13($digits));
        }

        // Only 978 and 979 are book numbers; other 13-digit barcodes are not ISBNs.
        // 979-0 is printed music (ISMN), which looks like an ISBN but is not one.
        if (preg_match('/\A97[89]\d{10}\z/', $digits) === 1 && ! str_starts_with($digits, '9790') && self::isbn13CheckDigitHolds($digits)) {
            return new self($digits);
        }

        throw InvalidIsbn::notAnIsbn($isbn);
    }

    public function toString(): string
    {
        return $this->value;
    }

    public function equals(Isbn $other): bool
    {
        return $this->value === $other->value;
    }

    /** Weights run from 10 down to 1; the sum must divide by 11, and X counts as 10. */
    private static function isbn10CheckDigitHolds(string $isbn10): bool
    {
        $sum = 0;

        foreach (str_split(strtoupper($isbn10)) as $position => $character) {
            $sum += (10 - $position) * ($character === 'X' ? 10 : (int) $character);
        }

        return $sum % 11 === 0;
    }

    /** Weights alternate 1 and 3; the sum must divide by 10. */
    private static function isbn13CheckDigitHolds(string $isbn13): bool
    {
        return self::isbn13WeightedSum($isbn13) % 10 === 0;
    }

    /** Weights alternate 1 and 3, starting with 1. */
    private static function isbn13WeightedSum(string $digits): int
    {
        $sum = 0;

        foreach (str_split($digits) as $position => $character) {
            $sum += ($position % 2 === 0 ? 1 : 3) * (int) $character;
        }

        return $sum;
    }

    /** Prefix 978, drop the old check digit, and compute the new one. */
    private static function convertToIsbn13(string $isbn10): string
    {
        $body = '978'.substr($isbn10, 0, 9);

        return $body.((10 - self::isbn13WeightedSum($body) % 10) % 10);
    }
}
