<?php

declare(strict_types=1);

namespace Tests\Doubles;

use Bathys\Domain\Book\BookId;
use Bathys\Domain\Book\CoverUrl;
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

    public int $isbnCalls = 0;

    public ?Isbn $lastIsbnAsked = null;

    /** @var list<CoverUrl> */
    public array $discarded = [];

    /** @param  Closure|null  $onCall  runs inside the call, to simulate the world changing during a slow lookup; $onDiscard runs when a cover is discarded, so a test can inspect the world at that moment */
    public function __construct(private ?FoundCover $answer = null, private ?Closure $onCall = null, private ?CoverUrl $isbnCover = null, private ?Closure $onDiscard = null) {}

    public function coverFor(BookId $id, Title $title, array $authors, bool $wantCover = true): ?FoundCover
    {
        $this->calls++;
        $this->lastWantCover = $wantCover;
        if ($this->onCall !== null) {
            ($this->onCall)();
        }

        return $this->answer;
    }

    public function coverForIsbn(BookId $id, Isbn $isbn): ?CoverUrl
    {
        $this->isbnCalls++;
        $this->lastIsbnAsked = $isbn;

        return $this->isbnCover;
    }

    public function discardCover(BookId $id, CoverUrl $previous, CoverUrl $current): void
    {
        if ($this->onDiscard !== null) {
            ($this->onDiscard)();
        }
        $this->discarded[] = $previous;
    }
}
