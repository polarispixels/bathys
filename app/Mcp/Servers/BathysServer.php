<?php

declare(strict_types=1);

namespace App\Mcp\Servers;

use App\Mcp\Tools\AddBookTool;
use App\Mcp\Tools\GetBookTool;
use App\Mcp\Tools\ListCategoriesTool;
use App\Mcp\Tools\SearchBooksTool;
use App\Mcp\Tools\SetEditionTool;
use App\Mcp\Tools\UpdateBookTool;
use Laravel\Mcp\Server;
use Laravel\Mcp\Server\Attributes\Instructions;
use Laravel\Mcp\Server\Attributes\Name;
use Laravel\Mcp\Server\Attributes\Version;
use Laravel\Mcp\Server\Tool;

#[Name('Bathys')]
#[Version('0.22.0')]
#[Instructions(<<<'TEXT'
Bathys is Ryan's catalog for a personal development and business library.

Each book has a status: "shelf" means he owns it, "wanted" means it is on his wishlist.

Depth runs 0 to 5 and follows Mortimer Adler's reading levels: 0 not yet read, 1 inspected (skim), 2 inspected (superficial read), 3 analytical (partial), 4 analytical (complete), 5 syntopical.

Adding a book that is already in the catalog is refused. The one exception: a wanted book added for the shelf moves to the shelf.

Inspectional notes (the inspectionalNotes field) say what an inspectional read tells you about a book. They are written automatically for every book, and you can rewrite them with update-book.

Analytical notes (the readingNotes field) are a book's long-form study guide in Markdown, shown on its public page. Write them only when Ryan asks, and quote the book sparingly.

Name another book in either kind of notes as [[Exact Title]], using its title in the catalog.
TEXT)]
class BathysServer extends Server
{
    /** @var array<int, class-string<Tool>> */
    protected array $tools = [
        SearchBooksTool::class,
        GetBookTool::class,
        ListCategoriesTool::class,
        AddBookTool::class,
        UpdateBookTool::class,
        SetEditionTool::class,
    ];
}
