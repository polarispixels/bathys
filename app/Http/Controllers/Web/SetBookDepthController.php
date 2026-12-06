<?php

declare(strict_types=1);

namespace App\Http\Controllers\Web;

use Bathys\Application\BookNotFound;
use Bathys\Application\SetDepth;
use Bathys\Domain\Book\BookId;
use Bathys\Domain\Book\Depth;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Symfony\Component\HttpKernel\Exception\NotFoundHttpException;

/**
 * Sets how deeply a book has been read, from its page. A driving adapter: it
 * checks the input, calls the use case, and sends the reader back to the page.
 */
final class SetBookDepthController
{
    public function __invoke(Request $request, string $id, SetDepth $setDepth): RedirectResponse
    {
        // `integer` takes 3 and "3" (a form sends text) and refuses 2.5, "three", [] and null.
        // `numeric` is there for one case: `integer` alone lets a JSON `true` through as 1.
        $validated = $request->validate([
            'depth' => ['required', 'numeric', 'integer', 'between:0,5'],
        ]);

        try {
            $setDepth->execute(BookId::fromString($id), Depth::from((int) $validated['depth']));
        } catch (BookNotFound) {
            throw new NotFoundHttpException;
        }

        return redirect()->route('books.show', $id);
    }
}
