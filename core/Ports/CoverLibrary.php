<?php

declare(strict_types=1);

namespace Bathys\Ports;

use Bathys\Domain\Book\Author;
use Bathys\Domain\Book\BookId;
use Bathys\Domain\Book\Isbn;
use Bathys\Domain\Book\Title;

/** A port to a source of book covers. The book id names the stored file. Returns null when nothing is found or the source fails. */
interface CoverLibrary
{
    /**
     * @param  list<Author>  $authors
     */
    public function coverFor(BookId $id, Title $title, array $authors, ?Isbn $isbn): ?FoundCover;
}
