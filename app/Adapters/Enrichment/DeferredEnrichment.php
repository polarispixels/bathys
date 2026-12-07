<?php

declare(strict_types=1);

namespace App\Adapters\Enrichment;

use Bathys\Application\EnrichBook;
use Bathys\Domain\Book\BookId;
use Bathys\Ports\EnrichmentRequests;
use Illuminate\Support\Facades\Log;
use Throwable;

use function Illuminate\Support\defer;

/**
 * Runs the enrichment after the HTTP response has been sent, so adding a book
 * stays fast. There is no queue to run: the work happens in the same PHP
 * process, just later. Whatever goes wrong is logged and never reaches the
 * person who added the book.
 */
final class DeferredEnrichment implements EnrichmentRequests
{
    public function request(BookId $id): void
    {
        defer(function () use ($id): void {
            try {
                app(EnrichBook::class)->execute($id);
            } catch (Throwable $e) {
                Log::warning('Enrichment failed.', [
                    'book' => $id->toString(),
                    'exception' => $e::class,
                    'message' => $e->getMessage(),
                ]);
            }
        });
    }
}
