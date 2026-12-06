<?php

declare(strict_types=1);

namespace Tests\Adapters\Persistence;

use App\Models\CategoryRecord;
use Bathys\Ports\CategoryRepository;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\Shared\CategoryRepositoryContract;
use Tests\TestCase;

/**
 * Runs the shared category suite against real Postgres, so the database
 * adapter must behave exactly like the in-memory double.
 */
final class EloquentCategoryRepositoryTest extends TestCase
{
    use CategoryRepositoryContract;
    use RefreshDatabase;

    /**
     * A migration loads the first categories outside the test transaction.
     * These tests need an empty repository, so clear it first.
     */
    protected function setUp(): void
    {
        parent::setUp();

        CategoryRecord::query()->delete();
    }

    protected function makeRepository(): CategoryRepository
    {
        return app(CategoryRepository::class);
    }
}
