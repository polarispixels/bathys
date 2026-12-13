<?php

declare(strict_types=1);

namespace Tests\Doubles;

use Bathys\Domain\Book\Title;
use Bathys\Ports\BookDescriber;
use Bathys\Ports\BookDescription;
use Bathys\Ports\LibraryBook;
use Closure;

/** A fake that returns a fixed answer, counts calls, and remembers the category names it was offered. */
final class FakeBookDescriber implements BookDescriber
{
    public int $calls = 0;

    /** @var list<string> */
    public array $offeredNames = [];

    /** @var list<LibraryBook> */
    public array $offeredLibrary = [];

    /** @param  Closure|null  $onCall  runs inside the call, to simulate the world changing during a slow lookup */
    public function __construct(private ?BookDescription $answer = null, private ?Closure $onCall = null) {}

    public function describe(Title $title, array $authors, array $categoryNames, array $library = []): ?BookDescription
    {
        $this->calls++;
        $this->offeredNames = $categoryNames;
        $this->offeredLibrary = $library;
        if ($this->onCall !== null) {
            ($this->onCall)();
        }

        return $this->answer;
    }
}
