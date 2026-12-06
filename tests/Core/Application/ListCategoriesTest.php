<?php

declare(strict_types=1);

use Bathys\Application\AddCategory;
use Bathys\Application\ListCategories;
use Bathys\Domain\Category\CategoryName;
use Tests\Doubles\InMemoryCategoryRepository;
use Tests\Doubles\SequentialIdGenerator;

it('lists categories by name, ignoring case', function () {
    $repo = new InMemoryCategoryRepository;
    $add = new AddCategory($repo, new SequentialIdGenerator);
    foreach (['history', 'Business', 'fiction'] as $name) {
        $add->execute(CategoryName::fromString($name));
    }

    $names = array_map(fn ($category) => $category->name()->toString(), (new ListCategories($repo))->execute());

    expect($names)->toBe(['Business', 'fiction', 'history']);
});

it('lists nothing when there are none', function () {
    expect((new ListCategories(new InMemoryCategoryRepository))->execute())->toBe([]);
});
