<?php

declare(strict_types=1);

namespace Bathys\Ports;

use Bathys\Domain\Book\Summary;

/** What a describer says about a book: a summary and the names of categories that fit it. */
final readonly class BookDescription
{
    /**
     * @param  list<string>  $categoryNames
     */
    public function __construct(
        public ?Summary $summary,
        public array $categoryNames = [],
    ) {}
}
