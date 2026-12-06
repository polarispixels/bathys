<?php

declare(strict_types=1);

use Bathys\Domain\Book\BookId;
use Bathys\Domain\Book\CoverUrl;
use Bathys\Domain\Book\InvalidCoverUrl;
use Bathys\Domain\Book\InvalidIsbn;
use Bathys\Domain\Book\Isbn;
use Bathys\Domain\InvalidId;

it('accepts an https address', fn () => expect(CoverUrl::fromString('https://covers.openlibrary.org/b/id/1-L.jpg')->toString())->toBe('https://covers.openlibrary.org/b/id/1-L.jpg'));
it('upgrades http to https', fn () => expect(CoverUrl::fromString('http://covers.openlibrary.org/b/id/1-L.jpg')->toString())->toBe('https://covers.openlibrary.org/b/id/1-L.jpg'));
it('trims surrounding space', fn () => expect(CoverUrl::fromString("  https://covers.openlibrary.org/b/id/1-L.jpg\n")->toString())->toBe('https://covers.openlibrary.org/b/id/1-L.jpg'));
it('accepts an uppercase scheme', fn () => expect(CoverUrl::fromString('HTTPS://covers.openlibrary.org/x.jpg')->toString())->toBe('https://covers.openlibrary.org/x.jpg'));

it('rejects anything that is not a web address for an image host', fn (string $bad) => CoverUrl::fromString($bad))
    ->with([
        'ftp://covers.openlibrary.org/x.jpg',
        'covers.openlibrary.org/x.jpg',
        'javascript:alert(1)',
        'https:///x.jpg',
        'https://user:secret@covers.openlibrary.org/x.jpg',
        'https://covers.openlibrary.org/a b.jpg',
        "https://covers.openlibrary.org/x\u{0007}.jpg",
        '',
        'https://example.com/x.jpg"onerror="alert(1)',
        'https://example.com/<script>',
        "https://example.com/\u{202E}gpj.exe",
        "https://ex\u{00AD}ample.com/x.jpg",
        'https://пример.com/x.jpg',
        'https://169.254.169.254\\.example.com/x',
        'https://example.com/a\\b.jpg',
        'https://example.com/a^b.jpg',
    ])
    ->throws(InvalidCoverUrl::class);

it('compares by address', fn () => expect(CoverUrl::fromString('http://a.example/x.jpg')->equals(CoverUrl::fromString('https://a.example/x.jpg')))->toBeTrue());

it('lowercases the host and keeps the path as typed', fn () => expect(CoverUrl::fromString('https://EXAMPLE.com/X.jpg?Q=1')->toString())->toBe('https://example.com/X.jpg?Q=1'));
it('treats hosts that differ only in case as equal', fn () => expect(CoverUrl::fromString('https://EXAMPLE.com/x.jpg')->equals(CoverUrl::fromString('https://example.com/x.jpg')))->toBeTrue());

function addressOfLength(string $scheme, int $length): string
{
    return $scheme.'e.co/'.str_repeat('a', $length - strlen($scheme.'e.co/'));
}

it('accepts an https address of exactly 2,000 characters', fn () => expect(strlen(CoverUrl::fromString(addressOfLength('https://', 2000))->toString()))->toBe(2000));
it('rejects an https address of 2,001 characters', fn () => CoverUrl::fromString(addressOfLength('https://', 2001)))->throws(InvalidCoverUrl::class);
it('rejects an http address that is 2,001 characters once upgraded to https', fn () => CoverUrl::fromString(addressOfLength('http://', 2000)))->throws(InvalidCoverUrl::class);

it('keeps invalid UTF-8 out of error messages', function () {
    $cases = [
        [fn () => Isbn::fromString("97803064061\xFF"), InvalidIsbn::class],
        [fn () => CoverUrl::fromString("https://e.co/\xFF"), InvalidCoverUrl::class],
        [fn () => BookId::fromString("0192b4d8\xFF"), InvalidId::class],
    ];

    foreach ($cases as [$attempt, $class]) {
        try {
            $attempt();
            $this->fail('Expected '.$class);
        } catch (Throwable $e) {
            expect($e)->toBeInstanceOf($class)
                ->and(json_encode($e->getMessage()))->not->toBeFalse()
                ->and($e->getMessage())->toStartWith('That value');
        }
    }
});

it('does not copy a huge bad ISBN into the error message', function () {
    try {
        Isbn::fromString(str_repeat('1', 5000));
        $this->fail('Expected InvalidIsbn');
    } catch (InvalidIsbn $e) {
        expect(strlen($e->getMessage()))->toBeLessThan(200);
    }
});
