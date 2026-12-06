<?php

declare(strict_types=1);

use Bathys\Domain\Category\CategoryName;
use Bathys\Domain\Category\InvalidCategoryName;

it('cleans up spacing', fn () => expect(CategoryName::fromString('  Science   Fiction ')->toString())->toBe('Science Fiction'));
it('rejects a blank name', fn (string $blank) => CategoryName::fromString($blank))->with(['', '   ', "\u{00A0}"])->throws(InvalidCategoryName::class);
it('matches ignoring case but keeps the typed case', function () {
    $typed = CategoryName::fromString('fiction');

    expect($typed->equals(CategoryName::fromString('Fiction')))->toBeTrue()
        ->and($typed->toString())->toBe('fiction');
});
it('matches accented names ignoring case', function () {
    $upper = CategoryName::fromString('Économie');
    $lower = CategoryName::fromString('économie');
    $decomposed = CategoryName::fromString("E\u{0301}conomie");

    expect($upper->equals($lower))->toBeTrue()
        ->and($decomposed->equals($upper))->toBeTrue()
        ->and($decomposed->equals($lower))->toBeTrue();
});
it('tells different names apart', fn () => expect(CategoryName::fromString('Fiction')->equals(CategoryName::fromString('History')))->toBeFalse());
it('accepts a name of 100 characters', fn () => expect(CategoryName::fromString(str_repeat('é', 100))->toString())->toBe(str_repeat('é', 100)));
it('rejects a name of 101 characters', fn () => CategoryName::fromString(str_repeat('é', 101)))->throws(InvalidCategoryName::class, '100');
