<?php

declare(strict_types=1);

namespace Tests\Doubles;

use Bathys\Domain\Book\Title;
use Bathys\Ports\BookDescriber;
use Bathys\Ports\BookDescription;
use Closure;

/** A fake that returns a fixed answer, counts calls, and remembers the category names it was offered. */
final class FakeBookDescriber implements BookDescriber
{
    public int $calls = 0;

    /** @var list<string> */
    public array $offeredNames = [];

    /** @var list<string> */
    public array $offeredLibraryTitles = [];

    /** @param  Closure|null  $onCall  runs inside the call, to simulate the world changing during a slow lookup */
    public function __construct(private ?BookDescription $answer = null, private ?Closure $onCall = null) {}

    public function describe(Title $title, array $authors, array $categoryNames, array $libraryTitles = []): ?BookDescription
    {
        $this->calls++;
        $this->offeredNames = $categoryNames;
        $this->offeredLibraryTitles = $libraryTitles;
        if ($this->onCall !== null) {
            ($this->onCall)();
        }

        return $this->answer;
    }
}
