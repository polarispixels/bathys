<?php

declare(strict_types=1);

namespace Bathys\Ports;

use Bathys\Domain\Book\InspectionalNotes;
use Bathys\Domain\Book\Summary;

/** What a describer says about a book: a summary, the names of categories that fit it, and inspectional notes. */
final readonly class BookDescription
{
    /**
     * @param  list<string>  $categoryNames
     */
    public function __construct(
        public ?Summary $summary,
        public array $categoryNames = [],
        public ?InspectionalNotes $inspectionalNotes = null,
    ) {}
}
