<?php

declare(strict_types=1);

use Bathys\Application\AddCategory;
use Bathys\Application\CategoryNameTaken;
use Bathys\Domain\Category\CategoryName;
use Tests\Doubles\InMemoryCategoryRepository;
use Tests\Doubles\SequentialIdGenerator;

it('adds a category with the name as typed', function () {
    $repo = new InMemoryCategoryRepository;

    $category = (new AddCategory($repo, new SequentialIdGenerator))->execute(CategoryName::fromString('Fiction'));

    expect($category->name()->toString())->toBe('Fiction')
        ->and($repo->find($category->id())->name()->toString())->toBe('Fiction')
        ->and($repo->all())->toHaveCount(1);
});

it('refuses a name already in use, whatever its case or spacing', function (string $typed) {
    $repo = new InMemoryCategoryRepository;
    $add = new AddCategory($repo, new SequentialIdGenerator);
    $add->execute(CategoryName::fromString('Fiction'));

    expect(fn () => $add->execute(CategoryName::fromString($typed)))->toThrow(CategoryNameTaken::class)
        ->and($repo->all())->toHaveCount(1);
})->with(['fiction', 'FICTION', '  Fiction ']);
