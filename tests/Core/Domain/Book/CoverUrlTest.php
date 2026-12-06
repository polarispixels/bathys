<?php

declare(strict_types=1);

use Bathys\Domain\Book\CoverUrl;
use Bathys\Domain\Book\InvalidCoverUrl;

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
        fn () => 'https://covers.openlibrary.org/'.str_repeat('a', 2000),
    ])
    ->throws(InvalidCoverUrl::class);

it('compares by address', fn () => expect(CoverUrl::fromString('http://a.example/x.jpg')->equals(CoverUrl::fromString('https://a.example/x.jpg')))->toBeTrue());
