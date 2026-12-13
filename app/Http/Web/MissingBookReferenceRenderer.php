<?php

declare(strict_types=1);

namespace App\Http\Web;

use League\CommonMark\Node\Node;
use League\CommonMark\Renderer\ChildNodeRendererInterface;
use League\CommonMark\Renderer\NodeRendererInterface;
use League\CommonMark\Util\HtmlElement;

/** Renders a missing reference as its title and a small tag. The title is escaped. */
final class MissingBookReferenceRenderer implements NodeRendererInterface
{
    public function render(Node $node, ChildNodeRendererInterface $childRenderer): string
    {
        assert($node instanceof MissingBookReference);

        $tag = new HtmlElement('span', ['class' => 'not-in-library'], 'not in the library');

        // HtmlElement escapes attribute values but not contents, so escape the title here.
        return htmlspecialchars($node->title, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8').' '.$tag;
    }
}
