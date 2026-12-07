<?php

declare(strict_types=1);

use App\Adapters\Enrichment\ClaudeDescriber;
use Bathys\Domain\Book\Author;
use Bathys\Domain\Book\Title;
use GuzzleHttp\Client as Guzzle;
use GuzzleHttp\Handler\MockHandler;
use GuzzleHttp\HandlerStack;
use GuzzleHttp\Middleware;
use GuzzleHttp\Psr7\Response;
use Tests\TestCase;

uses(TestCase::class);

/**
 * @param  list<Response>  $responses
 * @param  list<array<string, mixed>>  $history
 */
function describer(array $responses, array &$history = [], string $key = 'test-key'): ClaudeDescriber
{
    $stack = HandlerStack::create(new MockHandler($responses));
    $stack->push(Middleware::history($history));

    return new ClaudeDescriber($key, 'claude-opus-5-5', new Guzzle(['handler' => $stack, 'http_errors' => false]), maxRetries: 0);
}

function messageResponse(array $text, string $stopReason = 'end_turn'): Response
{
    return new Response(200, ['Content-Type' => 'application/json'], json_encode([
        'id' => 'msg_1', 'type' => 'message', 'role' => 'assistant', 'model' => 'claude-opus-5-5',
        'content' => [['type' => 'text', 'text' => json_encode($text)]],
        'stop_reason' => $stopReason, 'stop_sequence' => null,
        'usage' => ['input_tokens' => 10, 'output_tokens' => 10],
    ], JSON_THROW_ON_ERROR));
}

function ask(ClaudeDescriber $describer): mixed
{
    return $describer->describe(Title::fromString('Good Strategy Bad Strategy'), [Author::fromString('Richard Rumelt')], ['Business', 'Leadership']);
}

it('returns the summary and categories for a book it knows', function () {
    $history = [];
    $described = ask(describer([messageResponse([
        'known' => true,
        'summary' => 'A book about strategy. It argues most strategies are not strategies.',
        'categories' => ['Business'],
    ])], $history));

    expect($described->summary->toString())->toStartWith('A book about strategy.')
        ->and($described->categoryNames)->toBe(['Business']);

    $request = $history[0]['request'];
    $body = json_decode((string) $request->getBody(), true);
    expect($request->getHeaderLine('Authorization'))->toBe('Bearer test-key')
        ->and($body['model'])->toBe('claude-opus-5-5')
        ->and($body)->not->toHaveKeys(['thinking', 'temperature', 'top_p'])
        ->and($body['output_config']['format']['type'])->toBe('json_schema')
        ->and($body['messages'][0]['content'])->toContain('Good Strategy Bad Strategy', 'Richard Rumelt', 'Business', 'Leadership');
});

it('returns null when the model does not know the book', function () {
    expect(ask(describer([messageResponse(['known' => false, 'summary' => null, 'categories' => []])])))->toBeNull();
});

it('returns null when the model refuses', function () {
    expect(ask(describer([messageResponse(['known' => true, 'summary' => 'x', 'categories' => []], 'refusal')])))->toBeNull();
});

it('keeps the categories but drops a summary the domain rejects', function () {
    $described = ask(describer([messageResponse(['known' => true, 'summary' => '   ', 'categories' => ['Business']])]));

    expect($described->summary)->toBeNull()
        ->and($described->categoryNames)->toBe(['Business']);
});

it('returns null on an API error', function () {
    expect(ask(describer([new Response(500, [], '{"type":"error","error":{"type":"api_error","message":"boom"}}')])))->toBeNull();
});

it('returns null when the reply is not JSON', function () {
    $garbled = new Response(200, ['Content-Type' => 'application/json'], json_encode([
        'id' => 'msg_1', 'type' => 'message', 'role' => 'assistant', 'model' => 'claude-opus-5-5',
        'content' => [['type' => 'text', 'text' => 'not json']],
        'stop_reason' => 'end_turn', 'stop_sequence' => null,
        'usage' => ['input_tokens' => 1, 'output_tokens' => 1],
    ]));

    expect(ask(describer([$garbled])))->toBeNull();
});

it('makes no request without an API key', function () {
    $history = [];

    expect(ask(describer([], $history, key: '')))->toBeNull();
    expect($history)->toBe([]);
});

it('drops a summary that is too long or contains a link, and keeps the categories', function (string $summary) {
    $described = ask(describer([messageResponse(['known' => true, 'summary' => $summary, 'categories' => ['Business']])]));

    expect($described->summary)->toBeNull()
        ->and($described->categoryNames)->toBe(['Business']);
})->with([
    'over 700 characters' => [str_repeat('a', 701)],
    'https link' => ['Read more at https://example.com now.'],
    'http link' => ['See http://example.com for more.'],
    'www link' => ['Visit www.example.com today.'],
]);

it('keeps a summary of exactly 700 characters', function () {
    $described = ask(describer([messageResponse(['known' => true, 'summary' => str_repeat('a', 700), 'categories' => []])]));

    expect($described->summary)->not->toBeNull();
});
