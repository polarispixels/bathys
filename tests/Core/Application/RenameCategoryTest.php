<?php

declare(strict_types=1);

use Bathys\Application\AddCategory;
use Bathys\Application\CategoryNameTaken;
use Bathys\Application\CategoryNotFound;
use Bathys\Application\RenameCategory;
use Bathys\Domain\Category\CategoryId;
use Bathys\Domain\Category\CategoryName;
use Tests\Doubles\InMemoryCategoryRepository;
use Tests\Doubles\SequentialIdGenerator;

it('renames a category and keeps its id', function () {
    $repo = new InMemoryCategoryRepository;
    $category = (new AddCategory($repo, new SequentialIdGenerator))->execute(CategoryName::fromString('Fiction'));

    (new RenameCategory($repo))->execute($category->id(), CategoryName::fromString('Novels'));

    $stored = $repo->find($category->id());
    expect($stored->name()->toString())->toBe('Novels')
        ->and($repo->all())->toHaveCount(1);
});

it('refuses another category\'s name', function () {
    $repo = new InMemoryCategoryRepository;
    $add = new AddCategory($repo, new SequentialIdGenerator);
    $add->execute(CategoryName::fromString('Fiction'));
    $history = $add->execute(CategoryName::fromString('History'));

    expect(fn () => (new RenameCategory($repo))->execute($history->id(), CategoryName::fromString('fiction')))
        ->toThrow(CategoryNameTaken::class)
        ->and($repo->find($history->id())->name()->toString())->toBe('History');
});

it('may change only the capitalization of its own name', function () {
    $repo = new InMemoryCategoryRepository;
    $category = (new AddCategory($repo, new SequentialIdGenerator))->execute(CategoryName::fromString('fiction'));

    (new RenameCategory($repo))->execute($category->id(), CategoryName::fromString('Fiction'));

    expect($repo->find($category->id())->name()->toString())->toBe('Fiction');
});

it('says so when there is no such category', function () {
    expect(fn () => (new RenameCategory(new InMemoryCategoryRepository))->execute(CategoryId::fromString('00000000-0000-7000-9000-000000000099'), CategoryName::fromString('Fiction')))
        ->toThrow(CategoryNotFound::class);
});
