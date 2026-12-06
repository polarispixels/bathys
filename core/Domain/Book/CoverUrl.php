<?php

declare(strict_types=1);

namespace Bathys\Domain\Book;

/**
 * A cover image address, as a value object: an https URL with a host and
 * nothing hidden in it. A plain string could hold a script, a file path, or a
 * link with a password in it, and the page would later render it. An http
 * address is upgraded to https, as a browser does for an image on an https
 * page.
 */
final readonly class CoverUrl
{
    private const MAX_LENGTH = 2000;

    private function __construct(private string $value) {}

    public static function fromString(string $url): self
    {
        $trimmed = preg_replace('/^\s+|\s+$/u', '', $url);

        if ($trimmed === null
            || $trimmed === ''
            || mb_strlen($trimmed) > self::MAX_LENGTH
            || preg_match('/[\s\p{Cc}]/u', $trimmed) !== 0) {
            throw InvalidCoverUrl::notAnHttpsUrl($url);
        }

        $parts = parse_url($trimmed);

        if ($parts === false
            || ! isset($parts['scheme'], $parts['host'])
            || $parts['host'] === ''
            || ! in_array(strtolower($parts['scheme']), ['http', 'https'], true)
            || isset($parts['user'])
            || isset($parts['pass'])) {
            throw InvalidCoverUrl::notAnHttpsUrl($url);
        }

        // Keep everything after the original scheme and swap in https.
        return new self('https'.substr($trimmed, strlen($parts['scheme'])));
    }

    public function toString(): string
    {
        return $this->value;
    }

    public function equals(CoverUrl $other): bool
    {
        return $this->value === $other->value;
    }
}
