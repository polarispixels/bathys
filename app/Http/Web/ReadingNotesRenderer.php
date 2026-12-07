<?php

declare(strict_types=1);

namespace App\Http\Web;

use Bathys\Domain\Book\ReadingNotes;
use League\CommonMark\Environment\Environment;
use League\CommonMark\Extension\CommonMark\CommonMarkCoreExtension;
use League\CommonMark\Extension\ExternalLink\ExternalLinkExtension;
use League\CommonMark\Extension\GithubFlavoredMarkdownExtension;
use League\CommonMark\MarkdownConverter;

/**
 * Turns a book's reading notes (Markdown) into HTML for its page.
 *
 * The notes are written through the MCP server, so the page treats them as
 * untrusted: raw HTML is stripped and javascript: style links are dropped
 * before the browser ever sees them. Links to other sites open in a new tab.
 */
final class ReadingNotesRenderer
{
    private readonly MarkdownConverter $converter;

    public function __construct()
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

        $this->converter = new MarkdownConverter($environment);
    }

    public function render(ReadingNotes $notes): string
    {
        return $this->converter->convert($notes->toString())->getContent();
    }
}
