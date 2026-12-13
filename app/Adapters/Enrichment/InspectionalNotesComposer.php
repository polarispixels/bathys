<?php

declare(strict_types=1);

namespace App\Adapters\Enrichment;

use Bathys\Domain\Book\InspectionalNotes;
use Throwable;

/**
 * Checks the structured inspectional answer from Claude and composes the
 * Markdown the page shows. Anything that breaks a rule returns null, so a
 * bad answer costs the notes and nothing else. Schemas cannot enforce counts
 * or lengths, so the checks live here.
 */
final class InspectionalNotesComposer
{
    private const MIN_IDEAS = 3;

    private const MAX_IDEAS = 6;

    private const MIN_PAIRS = 2;

    private const MAX_PAIRS = 4;

    /**
     * @param  list<string>  $libraryTitles  "Title by First Author" or "Title", as sent in the prompt
     */
    public function compose(mixed $data, array $libraryTitles): ?InspectionalNotes
    {
        if (! is_array($data)) {
            return null;
        }

        $oneThing = $this->text($data['oneThing'] ?? null, 600);
        $problem = $this->text($data['problem'] ?? null, 600);
        $keepInMind = $this->optionalText($data['keepInMind'] ?? null, 500);
        $tryThis = $this->optionalText($data['tryThis'] ?? null, 500);
        $ideas = $this->ideas($data['keyIdeas'] ?? null);
        $pairs = $this->pairs($data['pairsWith'] ?? null, $libraryTitles);

        if ($oneThing === null || $problem === null || $keepInMind === false || $tryThis === false || $ideas === null || $pairs === null) {
            return null;
        }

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
            return null;
        }
    }

    /** @return list<string>|null numbered Markdown lines */
    private function ideas(mixed $ideas): ?array
    {
        if (! is_array($ideas) || ! array_is_list($ideas) || count($ideas) < self::MIN_IDEAS || count($ideas) > self::MAX_IDEAS) {
            return null;
        }

        $lines = [];
        foreach ($ideas as $position => $idea) {
            $lead = is_array($idea) ? $this->text($idea['lead'] ?? null, 80) : null;
            $text = is_array($idea) ? $this->text($idea['text'] ?? null, 400) : null;
            if ($lead === null || $text === null) {
                return null;
            }
            // A lead reads as a heading sentence, so it ends in punctuation.
            if (preg_match('/[.!?:]$/u', $lead) !== 1) {
                $lead .= '.';
            }
            $lines[] = ($position + 1).". **{$lead}** {$text}";
        }

        return $lines;
    }

    /**
     * @param  list<string>  $libraryTitles
     * @return list<string>|null Markdown lines, library books first
     */
    private function pairs(mixed $pairs, array $libraryTitles): ?array
    {
        if (! is_array($pairs) || ! array_is_list($pairs) || count($pairs) < self::MIN_PAIRS || count($pairs) > self::MAX_PAIRS) {
            return null;
        }

        $inLibrary = [];
        $outside = [];
        foreach ($pairs as $pair) {
            $title = is_array($pair) ? $this->text($pair['title'] ?? null, 200) : null;
            $author = is_array($pair) ? $this->text($pair['author'] ?? null, 120) : null;
            $note = is_array($pair) ? $this->text($pair['note'] ?? null, 300) : null;
            if ($title === null || $author === null || $note === null) {
                return null;
            }

            $catalogTitle = $this->catalogTitle($title, $libraryTitles);
            $line = '- **[['.($catalogTitle ?? $title)."]]**, by {$author}: {$note}";
            if ($catalogTitle === null) {
                $outside[] = $line;
            } else {
                $inLibrary[] = $line;
            }
        }

        return [...$inLibrary, ...$outside];
    }

    /**
     * The catalog's own spelling of a title, when the library has it.
     *
     * @param  list<string>  $libraryTitles
     */
    private function catalogTitle(string $title, array $libraryTitles): ?string
    {
        $wanted = $this->normalize($title);

        foreach ($libraryTitles as $entry) {
            $cut = mb_strrpos($entry, ' by ');
            $bare = $cut === false ? $entry : mb_substr($entry, 0, $cut);

            // A title with no author may itself contain " by ", so try both readings.
            foreach (array_unique([$bare, $entry]) as $candidate) {
                if ($this->normalize($candidate) === $wanted && preg_match('/\[\[|\]\]/', $candidate) !== 1) {
                    return $candidate;
                }
            }
        }

        return null;
    }

    private function normalize(string $title): string
    {
        return mb_strtolower(trim(strtr($title, ['‘' => "'", '’' => "'", '“' => '"', '”' => '"'])));
    }

    /**
     * A trimmed, non-empty, single-line string within the limit, or null.
     *
     * The text lands on a public page, so it carries no Markdown links, images,
     * autolinks, HTML, escapes, or addresses. Rather than parse every link
     * form, we refuse the characters and patterns they all need.
     */
    private function text(mixed $value, int $max): ?string
    {
        if (! is_string($value)) {
            return null;
        }

        $value = trim($value);

        if ($value === ''
            || mb_strlen($value) > $max
            || preg_match('/[\r\n]/', $value) === 1
            || preg_match('/[\[\]<>\\\\`]/', $value) === 1
            || str_contains($value, '://')
            || preg_match('/www\./i', $value) === 1
            || preg_match('/\S@\S+\.\S/', $value) === 1) {
            return null;
        }

        return $value;
    }

    /** A line-leading field with a backslash before any character that would start a Markdown block. */
    private function leading(string $text): string
    {
        return preg_match('/^[#+*|=-]/', $text) === 1 ? '\\'.$text : $text;
    }

    /** null for none, false for a value that breaks a rule, else the text */
    private function optionalText(mixed $value, int $max): string|false|null
    {
        if ($value === null || (is_string($value) && trim($value) === '')) {
            return null;
        }

        return $this->text($value, $max) ?? false;
    }
}
