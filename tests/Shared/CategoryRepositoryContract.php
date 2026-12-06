<?php

declare(strict_types=1);

namespace Tests\Shared;

use Bathys\Domain\Category\Category;
use Bathys\Domain\Category\CategoryId;
use Bathys\Domain\Category\CategoryName;
use Bathys\Ports\CategoryRepository;

/**
 * One set of tests that every CategoryRepository must pass, the same idea as
 * BookRepositoryContract. Only the in-memory double runs it for now; the
 * database adapter joins in step 1d. It uses only PHPUnit assertions.
 */
trait CategoryRepositoryContract
{
    abstract protected function makeRepository(): CategoryRepository;

    public function test_a_saved_category_can_be_found_by_its_id(): void
    {
        $repository = $this->makeRepository();
        $id = CategoryId::fromString('00000000-0000-7000-9000-0000000000a1');
        $repository->save(new Category($id, CategoryName::fromString('Fiction')));

        $found = $repository->find($id);

        $this->assertNotNull($found);
        $this->assertTrue($found->id()->equals($id));
        $this->assertSame('Fiction', $found->name()->toString());
    }

    public function test_an_unknown_id_finds_nothing(): void
    {
        $this->assertNull($this->makeRepository()->find(CategoryId::fromString('00000000-0000-7000-9000-0000000000a2')));
    }

    public function test_a_removed_category_is_gone(): void
    {
        $repository = $this->makeRepository();
        $id = CategoryId::fromString('00000000-0000-7000-9000-0000000000a3');
        $repository->save(new Category($id, CategoryName::fromString('Fiction')));

        $repository->remove($id);

        $this->assertNull($repository->find($id));
        $this->assertSame([], $repository->all());
    }

    public function test_removing_an_unknown_id_is_harmless(): void
    {
        $repository = $this->makeRepository();

        $repository->remove(CategoryId::fromString('00000000-0000-7000-9000-0000000000a4'));

        $this->assertSame([], $repository->all());
    }

    public function test_all_returns_every_category(): void
    {
        $repository = $this->makeRepository();
        $repository->save(new Category(CategoryId::fromString('00000000-0000-7000-9000-0000000000a5'), CategoryName::fromString('Fiction')));
        $repository->save(new Category(CategoryId::fromString('00000000-0000-7000-9000-0000000000a6'), CategoryName::fromString('History')));

        $this->assertCount(2, $repository->all());
    }

    public function test_an_unsaved_change_is_not_stored(): void
    {
        $repository = $this->makeRepository();
        $id = CategoryId::fromString('00000000-0000-7000-9000-0000000000a7');
        $original = new Category($id, CategoryName::fromString('Fiction'));
        $repository->save($original);

        $repository->find($id)?->rename(CategoryName::fromString('Changed'));
        $original->rename(CategoryName::fromString('Also changed'));
        $repository->all()[0]->rename(CategoryName::fromString('Changed through all'));

        $this->assertSame('Fiction', $repository->find($id)?->name()->toString());
        $this->assertSame('Fiction', $repository->all()[0]->name()->toString());
    }

    public function test_saving_the_same_id_again_replaces_it(): void
    {
        $repository = $this->makeRepository();
        $id = CategoryId::fromString('00000000-0000-7000-9000-0000000000a8');
        $repository->save(new Category($id, CategoryName::fromString('Fiction')));
        $repository->save(new Category($id, CategoryName::fromString('Novels')));

        $this->assertCount(1, $repository->all());
        $this->assertSame('Novels', $repository->find($id)?->name()->toString());
    }
}
