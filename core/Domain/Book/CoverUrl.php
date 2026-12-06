<?php

declare(strict_types=1);

namespace Bathys\Domain\Book;

/**
 * A cover image address, as a value object: an https URL with a host and
 * nothing hidden in it. A plain string could hold a script, a file path, or a
 * link with a password in it, and the page would later render it. An http
 * address is upgraded to https, as a browser does for an image on an https
 * page. The host is lowercased, so two spellings of one address compare equal.
 *
 * An address is plain ASCII. One with non-ASCII characters must arrive
 * percent-encoded, or in punycode for the host.
 */
final readonly class CoverUrl
{
    public const MAX_LENGTH = 2000;

    private function __construct(private string $value) {}

    public static function fromString(string $url): self
    {
        $trimmed = preg_replace('/^\s+|\s+$/u', '', $url);

        // Printable ASCII only, and none of the characters that can break out of
        // an HTML attribute or that a URL never needs raw. A backslash is one of
        // them: a browser reads it as a slash in a web address, PHP does not, so
        // the two would disagree about the host. In the single-quoted PHP string
        // below, four backslashes reach the regex as two, which match one.
        if ($trimmed === null
            || preg_match('/\A[\x21-\x7E]+\z/', $trimmed) !== 1
            || preg_match('/["<>\\\\^`{|}]/', $trimmed) === 1) {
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

        // With no user info the host sits right after "scheme://", so swap in https
        // and the lowercased host, and keep path and query as typed.
        $hostStart = strlen($parts['scheme']) + 3;
        $host = $parts['host'];

        if (strtolower(substr($trimmed, $hostStart, strlen($host))) !== strtolower($host)) {
            throw InvalidCoverUrl::notAnHttpsUrl($url);
        }

        $https = 'https://'.strtolower($host).substr($trimmed, $hostStart + strlen($host));

        // Measure the stored form, not the input: an http address grows by one.
        if (mb_strlen($https, 'UTF-8') > self::MAX_LENGTH) {
            throw InvalidCoverUrl::notAnHttpsUrl($url);
        }

        return new self($https);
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
