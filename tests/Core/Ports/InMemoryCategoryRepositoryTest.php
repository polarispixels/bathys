<?php

declare(strict_types=1);

namespace Tests\Core\Ports;

use Bathys\Ports\CategoryRepository;
use PHPUnit\Framework\TestCase;
use Tests\Doubles\InMemoryCategoryRepository;
use Tests\Shared\CategoryRepositoryContract;

final class InMemoryCategoryRepositoryTest extends TestCase
{
    use CategoryRepositoryContract;

    protected function makeRepository(): CategoryRepository
    {
        return new InMemoryCategoryRepository;
    }
}
