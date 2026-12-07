<?php

declare(strict_types=1);

namespace App\Providers;

use App\Adapters\Clock\SystemClock;
use App\Adapters\Enrichment\ClaudeDescriber;
use App\Adapters\Enrichment\DeferredEnrichment;
use App\Adapters\Enrichment\OpenLibraryCovers;
use App\Adapters\Ids\UuidV7IdGenerator;
use App\Adapters\Persistence\EloquentBookRepository;
use App\Adapters\Persistence\EloquentCategoryRepository;
use Bathys\Ports\BookDescriber;
use Bathys\Ports\BookRepository;
use Bathys\Ports\CategoryRepository;
use Bathys\Ports\Clock;
use Bathys\Ports\CoverLibrary;
use Bathys\Ports\EnrichmentRequests;
use Bathys\Ports\IdGenerator;
use Illuminate\Support\ServiceProvider;

/**
 * The composition root: the one place that decides which adapter stands
 * behind each port. Use cases ask the container for a port, and this file is
 * where it learns the answer. Swap an adapter here and nothing else changes.
 */
final class CoreServiceProvider extends ServiceProvider
{
    public function register(): void
    {
        $this->app->bind(BookRepository::class, EloquentBookRepository::class);
        $this->app->bind(CategoryRepository::class, EloquentCategoryRepository::class);
        $this->app->bind(Clock::class, SystemClock::class);
        $this->app->bind(EnrichmentRequests::class, DeferredEnrichment::class);
        $this->app->bind(CoverLibrary::class, fn (): OpenLibraryCovers => new OpenLibraryCovers(
            (string) config('services.open_library.contact'),
            (string) config('app.url'),
            (string) config('app.version'),
        ));
        $this->app->bind(BookDescriber::class, fn (): ClaudeDescriber => new ClaudeDescriber(
            (string) config('services.anthropic.key'),
            (string) config('services.anthropic.model'),
        ));
        $this->app->bind(IdGenerator::class, UuidV7IdGenerator::class);
    }
}
