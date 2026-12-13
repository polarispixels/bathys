<?php

declare(strict_types=1);

namespace App\Http\Web;

use Bathys\Domain\Book\InspectionalNotes;
use Bathys\Domain\Book\ReadingNotes;
use League\CommonMark\Environment\Environment;
use League\CommonMark\Extension\CommonMark\CommonMarkCoreExtension;
use League\CommonMark\Extension\ExternalLink\ExternalLinkExtension;
use League\CommonMark\Extension\GithubFlavoredMarkdownExtension;
use League\CommonMark\MarkdownConverter;

/**
 * Turns a book's notes (Markdown) into HTML for its page. [[Title]] names a
 * book: a link to its page when the catalog has it, a "not in the library" tag
 * when not.
 *
 * The notes are written through the MCP server, so the page treats them as
 * untrusted: raw HTML is stripped and javascript: style links are dropped
 * before the browser ever sees them. Links to other sites open in a new tab.
 */
final class ReadingNotesRenderer
{
    public function render(ReadingNotes|InspectionalNotes $notes, BookTitles $titles = new BookTitles): string
    {
        return $this->converter($titles)->convert($notes->toString())->getContent();
    }

    private function converter(BookTitles $titles): MarkdownConverter
    {
        $environment = new Environment([
            'html_input' => 'strip',
            'allow_unsafe_links' => false,
            'max_nesting_level' => 20,
            'external_link' => [
                // Relative links (another book's page) count as internal.
                'internal_hosts' => [],
                'open_in_new_window' => true,
                'nofollow' => 'external',
                'noopener' => 'external',
                'noreferrer' => 'external',
            ],
        ]);
        $environment->addExtension(new CommonMarkCoreExtension);
        $environment->addExtension(new GithubFlavoredMarkdownExtension);
        $environment->addExtension(new ExternalLinkExtension);
        // Above the bracket parser (priority 20), so [[ is read before [ opens a link.
        $environment->addInlineParser(new BookReferenceParser($titles), 100);
        $environment->addRenderer(MissingBookReference::class, new MissingBookReferenceRenderer);

        return new MarkdownConverter($environment);
    }
}
