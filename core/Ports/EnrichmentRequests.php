<?php

declare(strict_types=1);

namespace Bathys\Ports;

use Bathys\Domain\Book\BookId;

/** A port: "please fill in this book's missing details". When and how it runs is the adapter's business. */
interface EnrichmentRequests
{
    public function request(BookId $id): void;
}
