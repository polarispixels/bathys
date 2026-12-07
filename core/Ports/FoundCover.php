<?php

declare(strict_types=1);

namespace Bathys\Ports;

use Bathys\Domain\Book\CoverUrl;
use Bathys\Domain\Book\Isbn;

/** What a cover library found: the cover (null when only the ISBN was asked for), and the ISBN of the edition it belongs to if it knows one. */
final readonly class FoundCover
{
    public function __construct(
        public ?CoverUrl $coverUrl,
        public ?Isbn $isbn = null,
    ) {}
}
