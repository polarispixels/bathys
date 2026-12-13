<?php

declare(strict_types=1);

namespace App\Adapters\Enrichment;

use Bathys\Domain\Book\InspectionalNotes;
use Bathys\Domain\Book\Title;
use Bathys\Ports\LibraryBook;
use Illuminate\Support\Facades\Log;
use Throwable;

/**
 * Checks the structured inspectional answer from Claude and composes the
 * Markdown the page shows. Anything that breaks a rule returns null, so a
 * bad answer costs the notes and nothing else. Schemas cannot enforce counts
 * or lengths, so the checks live here. A rejection is logged with the rule
 * that failed, never with the text.
 */
final class InspectionalNotesComposer
{
    private const MIN_IDEAS = 3;

    private const MAX_IDEAS = 6;

    private const MIN_PAIRS = 2;

    private const MAX_PAIRS = 4;

    /**
     * @param  list<LibraryBook>  $library  the other books in the catalog
     * @param  Title  $book  the book being described, for the log
     */
    public function compose(mixed $data, array $library, Title $book): ?InspectionalNotes
    {
        try {
            return $this->build($data, $library);
        } catch (RejectedAnswer $rejected) {
            Log::warning('Inspectional notes rejected.', ['title' => $book->toString(), 'rule' => $rejected->getMessage()]);

            return null;
        }
    }

    /**
     * @param  list<LibraryBook>  $library
     *
     * @throws RejectedAnswer
     */
    private function build(mixed $data, array $library): InspectionalNotes
    {
        if (! is_array($data)) {
            throw new RejectedAnswer('the inspectional answer is not an object');
        }

        $oneThing = $this->text($data['oneThing'] ?? null, 600, 'oneThing');
        $problem = $this->text($data['problem'] ?? null, 600, 'problem');
        $keepInMind = $this->optionalText($data['keepInMind'] ?? null, 500, 'keepInMind');
        $tryThis = $this->optionalText($data['tryThis'] ?? null, 500, 'tryThis');
        $ideas = $this->ideas($data['keyIdeas'] ?? null);
        $pairs = $this->pairs($data['pairsWith'] ?? null, $library);

        $sections = ["### The one thing\n\n".$this->leading($oneThing), "### The problem\n\n".$this->leading($problem), "### Key ideas\n\n".implode("\n", $ideas)];
        if ($keepInMind !== null) {
            $sections[] = "### Keep in mind\n\n".$this->leading($keepInMind);
        }
        if ($tryThis !== null) {
            $sections[] = "### Try this\n\n".$this->leading($tryThis);
        }
        $sections[] = "### Pairs with\n\n".implode("\n", $pairs);

        try {
            return InspectionalNotes::fromString(implode("\n\n", $sections));
        } catch (Throwable) {
            throw new RejectedAnswer('the composed notes break the domain rules (length or characters)');
        }
    }

    /**
     * @return list<string> numbered Markdown lines
     *
     * @throws RejectedAnswer
     */
    private function ideas(mixed $ideas): array
    {
        if (! is_array($ideas) || ! array_is_list($ideas) || count($ideas) < self::MIN_IDEAS || count($ideas) > self::MAX_IDEAS) {
            throw new RejectedAnswer('keyIdeas is not a list of 3 to 6');
        }

        $lines = [];
        foreach ($ideas as $position => $idea) {
            $lead = $this->text(is_array($idea) ? ($idea['lead'] ?? null) : null, 80, 'keyIdeas.lead');
            $text = $this->text(is_array($idea) ? ($idea['text'] ?? null) : null, 400, 'keyIdeas.text');
            // A lead reads as a heading sentence, so it ends in punctuation.
            if (preg_match('/[.!?:]$/u', $lead) !== 1) {
                $lead .= '.';
            }
            $lines[] = ($position + 1).". **{$lead}** {$text}";
        }

        return $lines;
    }

    /**
     * @param  list<LibraryBook>  $library
     * @return list<string> Markdown lines, library books first, repeats dropped
     *
     * @throws RejectedAnswer
     */
    private function pairs(mixed $pairs, array $library): array
    {
        if (! is_array($pairs) || ! array_is_list($pairs) || count($pairs) < self::MIN_PAIRS || count($pairs) > self::MAX_PAIRS) {
            throw new RejectedAnswer('pairsWith is not a list of 2 to 4');
        }

        $catalog = $this->catalogKeys($library);
        $seen = [];
        $inLibrary = [];
        $outside = [];

        foreach ($pairs as $pair) {
            $title = $this->text(is_array($pair) ? ($pair['title'] ?? null) : null, 200, 'pairsWith.title');
            $author = $this->text(is_array($pair) ? ($pair['author'] ?? null) : null, 120, 'pairsWith.author');
            $note = $this->text(is_array($pair) ? ($pair['note'] ?? null) : null, 300, 'pairsWith.note');

            $catalogTitle = $catalog[Title::matchKey($title)] ?? null;
            $used = $catalogTitle ?? $title;

            if (isset($seen[Title::matchKey($used)])) {
                continue;
            }
            $seen[Title::matchKey($used)] = true;

            $line = "- **[[{$used}]]**, by {$author}: {$note}";
            if ($catalogTitle === null) {
                $outside[] = $line;
            } else {
                $inLibrary[] = $line;
            }
        }

        if (count($seen) < self::MIN_PAIRS) {
            throw new RejectedAnswer('pairsWith has fewer than 2 distinct books');
        }

        return [...$inLibrary, ...$outside];
    }

    /**
     * Match keys that point at a catalog title, for both "Title" and "Title by Author".
     * A catalog title with square brackets is left out: it could not be used in a [[reference]].
     *
     * @param  list<LibraryBook>  $library
     * @return array<string, string> match key => the catalog's exact title
     */
    private function catalogKeys(array $library): array
    {
        $keys = [];
        foreach ($library as $entry) {
            $title = $entry->title->toString();
            if (preg_match('/[\[\]]/', $title) === 1) {
                continue;
            }

            $keys[Title::matchKey($title)] ??= $title;
            if ($entry->firstAuthor !== null) {
                $keys[Title::matchKey("{$title} by {$entry->firstAuthor->toString()}")] ??= $title;
            }
        }

        return $keys;
    }

    /**
     * A trimmed, non-empty, single-line string within the limit.
     *
     * The text lands on a public page, so it carries no Markdown links, images,
     * autolinks, HTML, escapes, or addresses. Rather than parse every link
     * form, we refuse the characters and patterns they all need.
     *
     * @throws RejectedAnswer
     */
    private function text(mixed $value, int $max, string $field): string
    {
        if (! is_string($value)) {
            throw new RejectedAnswer("{$field} is missing or not a string");
        }

        $value = trim($value);

        if ($value === '') {
            throw new RejectedAnswer("{$field} is blank");
        }
        if (mb_strlen($value) > $max) {
            throw new RejectedAnswer("{$field} is longer than {$max} characters");
        }
        if (preg_match('/[\r\n]/', $value) === 1) {
            throw new RejectedAnswer("{$field} has a line break");
        }
        if (preg_match('/[\[\]<>\\\\`]/', $value) === 1) {
            throw new RejectedAnswer("{$field} has a bracket, angle bracket, backslash, or backtick");
        }
        if (str_contains($value, '://') || preg_match('/www\./i', $value) === 1) {
            throw new RejectedAnswer("{$field} has a link");
        }
        if (preg_match('/\S@\S+\.\S/', $value) === 1) {
            throw new RejectedAnswer("{$field} has an email address");
        }

        return $value;
    }

    /**
     * @throws RejectedAnswer
     */
    private function optionalText(mixed $value, int $max, string $field): ?string
    {
        if ($value === null || (is_string($value) && trim($value) === '')) {
            return null;
        }

        return $this->text($value, $max, $field);
    }

    /** A line-leading field with a backslash before any character that would start a Markdown block. */
    private function leading(string $text): string
    {
        return preg_match('/^[#+*|=-]/', $text) === 1 ? '\\'.$text : $text;
    }
}
