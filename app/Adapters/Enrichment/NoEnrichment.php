<?php

declare(strict_types=1);

namespace App\Adapters\Enrichment;

use Bathys\Domain\Book\BookId;
use Bathys\Ports\EnrichmentRequests;

/** An adapter for the EnrichmentRequests port that does nothing. A placeholder until the real one is wired. */
final class NoEnrichment implements EnrichmentRequests
{
    public function request(BookId $id): void {}
}
