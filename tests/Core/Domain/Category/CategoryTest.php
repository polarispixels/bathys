<?php

declare(strict_types=1);

use Bathys\Domain\Category\Category;
use Bathys\Domain\Category\CategoryId;
use Bathys\Domain\Category\CategoryName;

it('is named, and answers to its name in any case', function () {
    $category = new Category(CategoryId::fromString('0192b4d8-7a3c-7e1f-9b2a-3c4d5e6f7a8b'), CategoryName::fromString('Fiction'));

    expect($category->isNamed(CategoryName::fromString('FICTION')))->toBeTrue()
        ->and($category->isNamed(CategoryName::fromString('History')))->toBeFalse();
});
it('can be renamed and keeps its id', function () {
    $id = CategoryId::fromString('0192b4d8-7a3c-7e1f-9b2a-3c4d5e6f7a8b');
    $category = new Category($id, CategoryName::fromString('Fiction'));

    $category->rename(CategoryName::fromString('Novels'));

    expect($category->name()->toString())->toBe('Novels')
        ->and($category->id()->equals($id))->toBeTrue();
});
