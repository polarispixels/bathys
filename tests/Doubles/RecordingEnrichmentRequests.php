<?php

declare(strict_types=1);

namespace Tests\Doubles;

use Bathys\Domain\Book\BookId;
use Bathys\Ports\EnrichmentRequests;

/** A fake that remembers which books were asked to be enriched. */
final class RecordingEnrichmentRequests implements EnrichmentRequests
{
    /** @var list<string> */
    public array $requested = [];

    public function request(BookId $id): void
    {
        $this->requested[] = $id->toString();
    }
}
