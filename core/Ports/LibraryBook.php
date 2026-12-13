<?php

declare(strict_types=1);

namespace Bathys\Ports;

use Bathys\Domain\Book\Author;
use Bathys\Domain\Book\Title;

/** One book already in the catalog, as a describer sees it: its title and first author, nothing else. */
final readonly class LibraryBook
{
    public function __construct(
        public Title $title,
        public ?Author $firstAuthor = null,
    ) {}
}
