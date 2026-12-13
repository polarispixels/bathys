<?php

declare(strict_types=1);

namespace App\Adapters\Enrichment;

use Anthropic\Client;
use Anthropic\Core\Exceptions\AnthropicException;
use Anthropic\Messages\TextBlock;
use Bathys\Domain\Book\Author;
use Bathys\Domain\Book\Summary;
use Bathys\Domain\Book\Title;
use Bathys\Ports\BookDescriber;
use Bathys\Ports\BookDescription;
use Bathys\Ports\LibraryBook;
use GuzzleHttp\Client as Guzzle;
use Illuminate\Support\Facades\Log;
use JsonException;
use Psr\Http\Client\ClientInterface;
use Throwable;

/**
 * Asks Claude for a short summary, fitting categories, and inspectional notes, through the official
 * SDK. The reply is constrained to a JSON schema, so we read fields instead of
 * parsing prose. If Claude says it does not know the book, we use nothing: a
 * confident invention would be worse than an empty summary.
 *
 * No key configured means no client and no request.
 */
final class ClaudeDescriber implements BookDescriber
{
    private const SYSTEM_PROMPT = <<<'TEXT'
You write catalog entries for a personal library of personal development and business books. You are given a title, its authors, a list of category names, and a list of the other books in the library.

Answer known: true only if you are confident you know this specific book. If you do not know it, answer known: false, summary null, categories empty, and inspectional null. Do not guess from the title.

The summary is 2 to 3 sentences on what the book is about and what it argues. Do not praise it, do not say why someone might own it, and do not use em dashes.

Choose at most two categories, only from the list you are given, or none if none fit.

Also write inspectional notes. They answer what a big fan of the book would tell someone in a bookstore: what it is about and the one thing to learn from it. Fill the inspectional object like this.
- oneThing: the main idea, in one or two sentences.
- problem: the question the author set out to answer, in one to three sentences.
- keyIdeas: three to six. Each has a short lead (a few words) and one or two sentences of text.
- keepInMind: only when a reader should know something before trusting the book, such as disputed claims, dated evidence, or a known controversy. Otherwise null.
- tryThis: one concrete action a reader could take, kept general, only when the book suggests one. Otherwise null.
- pairsWith: two to four books, each with its author and one short sentence on how it relates. Prefer books from the library list, and use their exact titles. Add a book outside the library only when a real fan of this book would mention it.

Voice for the notes: plain words, short sentences, active voice. Do not praise the book. Do not use em dashes. Do not invent statistics or facts you are not confident of. Quote at most a short phrase. Do not use links, line breaks, or square brackets inside any field.

If you know the book well enough for a summary but not well enough for these notes, set inspectional to null.
TEXT;

    private const MAX_SUMMARY_CHARACTERS = 700;

    /** Public so a test can check that every object in it is closed. */
    public const SCHEMA = [
        'type' => 'object',
        'properties' => [
            'known' => ['type' => 'boolean'],
            'summary' => ['type' => ['string', 'null']],
            'categories' => ['type' => 'array', 'items' => ['type' => 'string']],
            // anyOf, not a type list: the documented way to make an object nullable in structured outputs.
            'inspectional' => ['anyOf' => [[
                'type' => 'object',
                'properties' => [
                    'oneThing' => ['type' => 'string'],
                    'problem' => ['type' => 'string'],
                    'keyIdeas' => ['type' => 'array', 'items' => [
                        'type' => 'object',
                        'properties' => ['lead' => ['type' => 'string'], 'text' => ['type' => 'string']],
                        'required' => ['lead', 'text'],
                        'additionalProperties' => false,
                    ]],
                    'keepInMind' => ['type' => ['string', 'null']],
                    'tryThis' => ['type' => ['string', 'null']],
                    'pairsWith' => ['type' => 'array', 'items' => [
                        'type' => 'object',
                        'properties' => ['title' => ['type' => 'string'], 'author' => ['type' => 'string'], 'note' => ['type' => 'string']],
                        'required' => ['title', 'author', 'note'],
                        'additionalProperties' => false,
                    ]],
                ],
                'required' => ['oneThing', 'problem', 'keyIdeas', 'keepInMind', 'tryThis', 'pairsWith'],
                'additionalProperties' => false,
            ], ['type' => 'null']]],
        ],
        'required' => ['known', 'summary', 'categories', 'inspectional'],
        'additionalProperties' => false,
    ];

    private ?Client $client = null;

    /**
     * @param  ClientInterface|null  $transporter  lets tests put a Guzzle MockHandler behind the client. It must
     *                                             not throw on error statuses (Guzzle's http_errors off).
     */
    public function __construct(
        private string $apiKey,
        private string $model,
        private ?ClientInterface $transporter = null,
        private int $maxRetries = 0,
    ) {}

    public function describe(Title $title, array $authors, array $categoryNames, array $library): ?BookDescription
    {
        if ($this->apiKey === '') {
            return null;
        }

        try {
            $message = $this->client()->messages->create(
                maxTokens: 4000,
                messages: [['role' => 'user', 'content' => $this->prompt($title, $authors, $categoryNames, $library)]],
                model: $this->model,
                outputConfig: ['effort' => 'low', 'format' => ['type' => 'json_schema', 'schema' => self::SCHEMA]],
                system: self::SYSTEM_PROMPT,
            );

            if ($message->stopReason === 'refusal') {
                return null;
            }

            if ($message->stopReason === 'max_tokens') {
                // The JSON was cut off, so there is nothing safe to read. Raise maxTokens if this recurs.
                Log::warning('Book description cut off at the token limit.', ['title' => $title->toString(), 'stopReason' => 'max_tokens']);

                return null;
            }

            foreach ($message->content as $block) {
                if ($block instanceof TextBlock) {
                    return $this->descriptionFrom($block->text, $title, $library);
                }
            }

            return null;
        } catch (AnthropicException|JsonException $e) {
            Log::warning('Book description failed.', ['title' => $title->toString(), 'exception' => $e::class]);

            return null;
        }
    }

    /**
     * @param  list<LibraryBook>  $library
     *
     * @throws JsonException
     */
    private function descriptionFrom(string $json, Title $title, array $library): ?BookDescription
    {
        $data = json_decode($json, true, flags: JSON_THROW_ON_ERROR);

        if (! is_array($data) || ($data['known'] ?? false) !== true) {
            return null;
        }

        return new BookDescription(
            $this->summaryFrom($data['summary'] ?? null),
            array_values(array_filter((array) ($data['categories'] ?? []), is_string(...))),
            (new InspectionalNotesComposer)->compose($data['inspectional'] ?? null, $library, $title),
        );
    }

    private function summaryFrom(mixed $text): ?Summary
    {
        // A generated summary is shown on the page, so keep it short and link-free.
        if (! is_string($text)
            || mb_strlen($text) > self::MAX_SUMMARY_CHARACTERS
            || preg_match('~https?://|www\.~i', $text) === 1) {
            return null;
        }

        try {
            return Summary::fromString($text);
        } catch (Throwable) {
            return null;
        }
    }

    /**
     * @param  list<Author>  $authors
     * @param  list<string>  $categoryNames
     * @param  list<LibraryBook>  $library
     */
    private function prompt(Title $title, array $authors, array $categoryNames, array $library): string
    {
        return "Title: {$title->toString()}\n"
            .'Authors: '.($authors === [] ? '(none given)' : implode(', ', array_map(static fn (Author $a): string => $a->toString(), $authors)))."\n"
            .'Categories: '.($categoryNames === [] ? '(none)' : implode(', ', $categoryNames))."\n"
            .'Library: '.($library === [] ? '(none)' : implode('; ', array_map($this->libraryLine(...), $library)));
    }

    /** "Title by First Author", or just "Title". The prompt's format is this adapter's business. */
    private function libraryLine(LibraryBook $entry): string
    {
        return $entry->title->toString().($entry->firstAuthor === null ? '' : ' by '.$entry->firstAuthor->toString());
    }

    private function client(): Client
    {
        // http_errors is off because the SDK reads error statuses itself and
        // retries on them; Guzzle throwing first would hide them from it.
        $transporter = $this->transporter ?? new Guzzle(['timeout' => 60, 'http_errors' => false]);

        return $this->client ??= new Client(
            apiKey: $this->apiKey,
            requestOptions: ['transporter' => $transporter, 'maxRetries' => $this->maxRetries],
        );
    }
}
