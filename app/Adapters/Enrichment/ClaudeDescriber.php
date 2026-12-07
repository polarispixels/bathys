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
use GuzzleHttp\Client as Guzzle;
use Illuminate\Support\Facades\Log;
use JsonException;
use Psr\Http\Client\ClientInterface;
use Throwable;

/**
 * Asks Claude for a short summary and fitting categories, through the official
 * SDK. The reply is constrained to a JSON schema, so we read fields instead of
 * parsing prose. If Claude says it does not know the book, we use nothing: a
 * confident invention would be worse than an empty summary.
 *
 * No key configured means no client and no request.
 */
final class ClaudeDescriber implements BookDescriber
{
    private const SYSTEM_PROMPT = <<<'TEXT'
You write catalog entries for a personal library of personal development and business books. You are given a title, its authors, and a list of category names.

Answer known: true only if you are confident you know this specific book. If you do not know it, answer known: false, summary null, and categories empty. Do not guess from the title.

The summary is 2 to 3 sentences on what the book is about and what it argues. Do not praise it, do not say why someone might own it, and do not use em dashes.

Choose at most two categories, only from the list you are given, or none if none fit.
TEXT;

    private const MAX_SUMMARY_CHARACTERS = 700;

    private const SCHEMA = [
        'type' => 'object',
        'properties' => [
            'known' => ['type' => 'boolean'],
            'summary' => ['type' => ['string', 'null']],
            'categories' => ['type' => 'array', 'items' => ['type' => 'string']],
        ],
        'required' => ['known', 'summary', 'categories'],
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

    public function describe(Title $title, array $authors, array $categoryNames): ?BookDescription
    {
        if ($this->apiKey === '') {
            return null;
        }

        try {
            $message = $this->client()->messages->create(
                maxTokens: 2000,
                messages: [['role' => 'user', 'content' => $this->prompt($title, $authors, $categoryNames)]],
                model: $this->model,
                outputConfig: ['effort' => 'low', 'format' => ['type' => 'json_schema', 'schema' => self::SCHEMA]],
                system: self::SYSTEM_PROMPT,
            );

            if ($message->stopReason === 'refusal') {
                return null;
            }

            foreach ($message->content as $block) {
                if ($block instanceof TextBlock) {
                    return $this->descriptionFrom($block->text);
                }
            }

            return null;
        } catch (AnthropicException|JsonException $e) {
            Log::warning('Book description failed.', ['title' => $title->toString(), 'exception' => $e::class]);

            return null;
        }
    }

    /** @throws JsonException */
    private function descriptionFrom(string $json): ?BookDescription
    {
        $data = json_decode($json, true, flags: JSON_THROW_ON_ERROR);

        if (! is_array($data) || ($data['known'] ?? false) !== true) {
            return null;
        }

        return new BookDescription(
            $this->summaryFrom($data['summary'] ?? null),
            array_values(array_filter((array) ($data['categories'] ?? []), is_string(...))),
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
     */
    private function prompt(Title $title, array $authors, array $categoryNames): string
    {
        return "Title: {$title->toString()}\n"
            .'Authors: '.($authors === [] ? '(none given)' : implode(', ', array_map(static fn (Author $a): string => $a->toString(), $authors)))."\n"
            .'Categories: '.($categoryNames === [] ? '(none)' : implode(', ', $categoryNames));
    }

    private function client(): Client
    {
        // http_errors is off because the SDK reads error statuses itself and
        // retries on them; Guzzle throwing first would hide them from it.
        $transporter = $this->transporter ?? new Guzzle(['timeout' => 30, 'http_errors' => false]);

        return $this->client ??= new Client(
            apiKey: $this->apiKey,
            requestOptions: ['transporter' => $transporter, 'maxRetries' => $this->maxRetries],
        );
    }
}
