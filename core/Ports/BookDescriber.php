<?php

declare(strict_types=1);

namespace Bathys\Ports;

use Bathys\Domain\Book\Author;
use Bathys\Domain\Book\Title;

/** A port to something that can describe a book. Returns null when it does not know the book or fails. */
interface BookDescriber
{
    /**
     * @param  list<Author>  $authors
     * @param  list<string>  $categoryNames  the category names the book may be placed in
     * @param  list<string>  $libraryTitles  every other book in the catalog, as "Title by First Author" (or just "Title")
     */
    public function describe(Title $title, array $authors, array $categoryNames, array $libraryTitles): ?BookDescription;
}
