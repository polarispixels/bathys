<?php

declare(strict_types=1);

use Bathys\Domain\Book\InvalidIsbn;
use Bathys\Domain\Book\Isbn;

it('turns an ISBN-10 into its 13-digit form', function () {
    $isbn = Isbn::fromString('0-306-40615-2');

    expect($isbn->toString())->toBe('9780306406157')
        ->and($isbn->equals(Isbn::fromString('9780306406157')))->toBeTrue();
});

it('accepts an ISBN-10 with an X check digit, in either case', fn (string $given) => expect(Isbn::fromString($given)->toString())->toBe('9780804429573'))
    ->with(['0-8044-2957-X', '080442957x']);

it('accepts hyphens, spaces, and the dashes a web page uses', fn (string $given) => expect(Isbn::fromString($given)->toString())->toBe('9780306406157'))
    ->with(['978 0 306 40615 7', '978-0-306-40615-7', "978\u{2011}0\u{2011}306\u{2011}40615\u{2011}7", "978\u{00A0}0306406157", "978\u{00AD}0306406157", "\u{FEFF}9780306406157", "978\u{200B}0306406157", "978\u{2212}0306406157"]);

it('keeps a 979 ISBN-13 as given', fn () => expect(Isbn::fromString('979-10-90636-07-1')->toString())->toBe('9791090636071'));

it('refuses a printed-music number, which starts 979-0', fn (string $given) => Isbn::fromString($given))
    ->with(['9790000000001', '979-0-2600-0043-8'])
    ->throws(InvalidIsbn::class);

it('rejects a 13-digit barcode that is not a book', fn () => Isbn::fromString('4006381333931'))->throws(InvalidIsbn::class);

it('rejects anything that is not an ISBN', fn (string $bad) => Isbn::fromString($bad))
    ->with(['9780306406158', '0306406153', '978030640615', '03064061521', '03064X6152', '97803064O6157', '', 'ISBN 9780306406157'])
    ->throws(InvalidIsbn::class);
