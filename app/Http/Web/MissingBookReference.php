<?php

declare(strict_types=1);

namespace App\Http\Web;

use League\CommonMark\Node\Inline\AbstractInline;

/** A [[Title]] in notes that names no book in the catalog. */
final class MissingBookReference extends AbstractInline
{
    public function __construct(public readonly string $title)
    {
        parent::__construct();
    }
}
