<?php

declare(strict_types=1);

namespace Tests\Doubles;

use Bathys\Domain\Book\BookId;
use Bathys\Domain\Book\Isbn;
use Bathys\Domain\Book\Title;
use Bathys\Ports\CoverLibrary;
use Bathys\Ports\FoundCover;
use Closure;

/** A fake that returns a fixed answer and counts how often it was asked. */
final class FakeCoverLibrary implements CoverLibrary
{
    public int $calls = 0;

    public ?bool $lastWantCover = null;

    /** @param  Closure|null  $onCall  runs inside the call, to simulate the world changing during a slow lookup */
    public function __construct(private ?FoundCover $answer = null, private ?Closure $onCall = null) {}

    public function coverFor(BookId $id, Title $title, array $authors, ?Isbn $isbn, bool $wantCover = true): ?FoundCover
    {
        $this->calls++;
        $this->lastWantCover = $wantCover;
        if ($this->onCall !== null) {
            ($this->onCall)();
        }

        return $this->answer;
    }
}
