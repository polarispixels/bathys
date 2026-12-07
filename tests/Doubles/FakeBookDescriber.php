<?php

declare(strict_types=1);

namespace Tests\Doubles;

use Bathys\Domain\Book\Title;
use Bathys\Ports\BookDescriber;
use Bathys\Ports\BookDescription;

/** A fake that returns a fixed answer, counts calls, and remembers the category names it was offered. */
final class FakeBookDescriber implements BookDescriber
{
    public int $calls = 0;

    /** @var list<string> */
    public array $offeredNames = [];

    public function __construct(private ?BookDescription $answer = null) {}

    public function describe(Title $title, array $authors, array $categoryNames): ?BookDescription
    {
        $this->calls++;
        $this->offeredNames = $categoryNames;

        return $this->answer;
    }
}
