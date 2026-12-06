<?php

declare(strict_types=1);

namespace Tests\Core\Ports;

use Bathys\Domain\Category\CategoryId;
use Bathys\Ports\BookRepository;
use PHPUnit\Framework\TestCase;
use Tests\Doubles\InMemoryBookRepository;
use Tests\Shared\BookRepositoryContract;

final class InMemoryBookRepositoryTest extends TestCase
{
    use BookRepositoryContract;

    protected function makeRepository(): BookRepository
    {
        return new InMemoryBookRepository;
    }

    protected function ensureCategoryExists(CategoryId $id): void
    {
        // The in-memory double keeps ids only; it needs no stored category.
    }
}
