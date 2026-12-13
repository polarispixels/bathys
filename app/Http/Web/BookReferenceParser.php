<?php

declare(strict_types=1);

namespace App\Http\Web;

use League\CommonMark\Extension\CommonMark\Node\Inline\Link;
use League\CommonMark\Parser\Inline\InlineParserInterface;
use League\CommonMark\Parser\Inline\InlineParserMatch;
use League\CommonMark\Parser\InlineParserContext;

/**
 * Reads [[Exact Title]] in notes. A title in the catalog becomes a link to its
 * page; any other becomes plain text plus a "not in the library" tag.
 */
final class BookReferenceParser implements InlineParserInterface
{
    public function __construct(private readonly BookTitles $titles) {}

    public function getMatchDefinition(): InlineParserMatch
    {
        // No brackets or line breaks inside, 1 to 200 characters.
        return InlineParserMatch::regex('\[\[([^\[\]\r\n]{1,200})\]\]');
    }

    public function parse(InlineParserContext $inlineContext): bool
    {
        $title = trim($inlineContext->getSubMatches()[0]);
        if ($title === '') {
            return false;
        }

        $inlineContext->getCursor()->advanceBy($inlineContext->getFullMatchLength());

        $id = $this->titles->idFor($title);
        if ($id !== null) {
            // Link's second argument becomes its text, escaped by the core renderer.
            $inlineContext->getContainer()->appendChild(new Link('/books/'.$id, $title));

            return true;
        }

        $inlineContext->getContainer()->appendChild(new MissingBookReference($title));

        return true;
    }
}
