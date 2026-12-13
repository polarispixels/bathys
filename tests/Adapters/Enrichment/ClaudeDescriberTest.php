<?php

declare(strict_types=1);

use App\Adapters\Enrichment\ClaudeDescriber;
use Bathys\Domain\Book\Author;
use Bathys\Domain\Book\Title;
use Bathys\Ports\LibraryBook;
use GuzzleHttp\Client as Guzzle;
use GuzzleHttp\Handler\MockHandler;
use GuzzleHttp\HandlerStack;
use GuzzleHttp\Middleware;
use GuzzleHttp\Psr7\Response;
use Illuminate\Support\Facades\Log;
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

function libraryBook(string $title, ?string $author = null): LibraryBook
{
    return new LibraryBook(Title::fromString($title), $author === null ? null : Author::fromString($author));
}

/** @param  list<LibraryBook>  $library */
function ask(ClaudeDescriber $describer, array $library = []): mixed
{
    return $describer->describe(Title::fromString('Good Strategy Bad Strategy'), [Author::fromString('Richard Rumelt')], ['Business', 'Leadership'], $library);
}

/**
 * A valid inspectional answer; pass overrides to break one field.
 *
 * @param  array<string, mixed>  $overrides
 * @return array<string, mixed>
 */
function inspectional(array $overrides = []): array
{
    return array_replace([
        'oneThing' => 'Good strategy faces the problem and picks a focus.',
        'problem' => 'Why do so many plans fail?',
        'keyIdeas' => [
            ['lead' => 'Two kinds of failure.', 'text' => 'We fail by choosing badly.'],
            ['lead' => 'Name the challenge', 'text' => 'A diagnosis comes first.'],
            ['lead' => 'Coherent action!', 'text' => 'Actions must reinforce each other.'],
        ],
        'keepInMind' => null,
        'tryThis' => null,
        'pairsWith' => [
            ['title' => 'Playing to Win', 'author' => 'A. G. Lafley', 'note' => 'A practical strategy cascade.'],
            ['title' => 'Atomic Habits', 'author' => 'James Clear', 'note' => 'Small changes, applied daily.'],
        ],
    ], $overrides);
}

/** @param  array<string, mixed>  $inspectional */
function answerWith(array $inspectional): Response
{
    return messageResponse(['known' => true, 'summary' => 'A book about strategy.', 'categories' => ['Business'], 'inspectional' => $inspectional]);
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

it('composes the inspectional notes in the approved template', function () {
    $described = ask(describer([answerWith(inspectional())]));

    expect($described->inspectionalNotes->toString())->toBe(<<<'MD'
    ### The one thing

    Good strategy faces the problem and picks a focus.

    ### The problem

    Why do so many plans fail?

    ### Key ideas

    1. **Two kinds of failure.** We fail by choosing badly.
    2. **Name the challenge.** A diagnosis comes first.
    3. **Coherent action!** Actions must reinforce each other.

    ### Pairs with

    - **[[Playing to Win]]**, by A. G. Lafley: A practical strategy cascade.
    - **[[Atomic Habits]]**, by James Clear: Small changes, applied daily.
    MD);
});

it('includes Keep in mind and Try this when given, and treats empty strings as absent', function () {
    $both = ask(describer([answerWith(inspectional(['keepInMind' => 'Some evidence is dated.', 'tryThis' => 'Write down your biggest obstacle.']))]));
    $empty = ask(describer([answerWith(inspectional(['keepInMind' => '  ', 'tryThis' => '']))]));

    expect($both->inspectionalNotes->toString())
        ->toContain("### Keep in mind\n\nSome evidence is dated.\n\n### Try this\n\nWrite down your biggest obstacle.\n\n### Pairs with")
        ->and($empty->inspectionalNotes->toString())->not->toContain('Keep in mind')->not->toContain('Try this');
});

it('puts library pairs first and uses the catalog title, matching case and curly quotes', function () {
    $pairs = [
        ['title' => 'Playing to Win', 'author' => 'A. G. Lafley', 'note' => 'Outside.'],
        ['title' => 'the e-myth revisited', 'author' => 'Michael Gerber', 'note' => 'Library one.'],
        ['title' => 'Don’t Make Me Think', 'author' => 'Steve Krug', 'note' => 'Library two.'],
    ];
    $described = ask(describer([answerWith(inspectional(['pairsWith' => $pairs]))]), [
        libraryBook('The E-Myth Revisited', 'Michael E. Gerber'),
        libraryBook("Don't Make Me Think"),
    ]);

    expect($described->inspectionalNotes->toString())->toEndWith(
        "- **[[The E-Myth Revisited]]**, by Michael Gerber: Library one.\n"
        ."- **[[Don't Make Me Think]]**, by Steve Krug: Library two.\n"
        .'- **[[Playing to Win]]**, by A. G. Lafley: Outside.'
    );
});

it('drops only the inspectional notes when they break a rule, and keeps the summary and categories', function (array $overrides) {
    $described = ask(describer([answerWith(inspectional($overrides))]));

    expect($described->inspectionalNotes)->toBeNull()
        ->and($described->summary->toString())->toBe('A book about strategy.')
        ->and($described->categoryNames)->toBe(['Business']);
})->with(function () {
    $idea = ['lead' => 'Lead.', 'text' => 'Text.'];
    $pair = ['title' => 'Atomic Habits', 'author' => 'James Clear', 'note' => 'Note.'];

    return [
        'too few ideas' => [['keyIdeas' => [$idea, $idea]]],
        'too many ideas' => [['keyIdeas' => array_fill(0, 7, $idea)]],
        'too few pairs' => [['pairsWith' => [$pair]]],
        'too many pairs' => [['pairsWith' => array_fill(0, 5, $pair)]],
        'a url' => [['problem' => 'See https://example.com for more.']],
        'a www link' => [['oneThing' => 'Visit www.example.com now.']],
        'a newline' => [['oneThing' => "Line one.\nLine two."]],
        'a wiki link' => [['problem' => 'It echoes [[Another Book]].']],
        'a markdown image' => [['oneThing' => 'Look ![](//x.gif) here.']],
        'a protocol-relative link' => [['problem' => 'See [a](//evil) now.']],
        'an escaped scheme' => [['problem' => 'Go to https\\://evil today.']],
        'an ftp scheme' => [['oneThing' => 'Fetch ftp://evil now.']],
        'an email address' => [['keepInMind' => 'Write admin@evil.example today.']],
        'an angle bracket' => [['tryThis' => 'Use <b>bold</b> text.']],
        'an autolink' => [['oneThing' => 'Open <//evil> now.']],
        'a backtick' => [['problem' => 'Run `rm` now.']],
        'a backslash' => [['oneThing' => 'A back\\slash.']],
        'a bracket in an idea text' => [['keyIdeas' => [['lead' => 'Lead.', 'text' => 'Has [brackets].'], $idea, $idea]]],
        'a link in a pair note' => [['pairsWith' => [['title' => 'Atomic Habits', 'author' => 'James Clear', 'note' => 'See www.evil.example.'], $pair]]],
        'a closing wiki bracket' => [['problem' => 'It echoes Another Book]].']],
        'a bracket in a pair title' => [['pairsWith' => [['title' => 'Bad [Title]', 'author' => 'A', 'note' => 'n.'], $pair]]],
        'an overlong field' => [['oneThing' => str_repeat('a', 601)]],
        'an overlong lead' => [['keyIdeas' => [['lead' => str_repeat('a', 81), 'text' => 'Text.'], $idea, $idea]]],
        'a blank text' => [['keyIdeas' => [['lead' => 'Lead.', 'text' => ' '], $idea, $idea]]],
        'a blank problem' => [['problem' => '  ']],
        'a missing field' => [['pairsWith' => [['title' => 'Atomic Habits', 'note' => 'n.'], $pair]]],
    ];
});

it('returns no inspectional notes when the model sends null or leaves it out', function () {
    $null = ask(describer([messageResponse(['known' => true, 'summary' => 'A book.', 'categories' => [], 'inspectional' => null])]));
    $missing = ask(describer([messageResponse(['known' => true, 'summary' => 'A book.', 'categories' => []])]));

    expect($null->inspectionalNotes)->toBeNull()->and($null->summary)->not->toBeNull()
        ->and($missing->inspectionalNotes)->toBeNull();
});

it('returns null for a book it does not know, even with inspectional notes in the reply', function () {
    expect(ask(describer([messageResponse(['known' => false, 'summary' => null, 'categories' => [], 'inspectional' => inspectional()])])))->toBeNull();
});

it('sends the library titles, the inspectional schema, and a larger token budget', function () {
    $history = [];
    ask(describer([answerWith(inspectional())], $history), [libraryBook('Atomic Habits', 'James Clear'), libraryBook('Deep Work', 'Cal Newport')]);

    $body = json_decode((string) $history[0]['request']->getBody(), true);
    expect($body['messages'][0]['content'])->toContain('Library: Atomic Habits by James Clear; Deep Work by Cal Newport')
        ->and($body['max_tokens'])->toBe(4000)
        ->and($body['output_config']['format']['schema']['properties'])->toHaveKey('inspectional')
        ->and($body['system'])->toContain('inspectional notes');
});

it('neutralizes block syntax at the start of a line-leading field', function (string $start) {
    $described = ask(describer([answerWith(inspectional(['oneThing' => "{$start} Big idea.", 'keepInMind' => "{$start} Careful."]))]));

    expect($described->inspectionalNotes->toString())
        ->toContain("### The one thing\n\n\\{$start} Big idea.")
        ->toContain("### Keep in mind\n\n\\{$start} Careful.");
})->with(['#', '-', '+', '*', '|', '=']);

it('matches a pair that echoes "Title by Author" to the bare catalog title, in the library group', function () {
    $pairs = [
        ['title' => 'Playing to Win', 'author' => 'A. G. Lafley', 'note' => 'Outside.'],
        ['title' => 'Atomic Habits by James Clear', 'author' => 'James Clear', 'note' => 'Library.'],
    ];
    $described = ask(describer([answerWith(inspectional(['pairsWith' => $pairs]))]), [libraryBook('Atomic Habits', 'James Clear')]);

    expect($described->inspectionalNotes->toString())->toEndWith(
        "- **[[Atomic Habits]]**, by James Clear: Library.\n"
        .'- **[[Playing to Win]]**, by A. G. Lafley: Outside.'
    );
});

it('matches double-spaced and curly-quoted pair titles to the catalog spelling', function () {
    $pairs = [
        ['title' => 'Don’t  Make   Me Think', 'author' => 'Steve Krug', 'note' => 'One.'],
        ['title' => 'DEEP WORK', 'author' => 'Cal Newport', 'note' => 'Two.'],
    ];
    $described = ask(describer([answerWith(inspectional(['pairsWith' => $pairs]))]), [libraryBook("Don't Make Me Think"), libraryBook('Deep Work')]);

    expect($described->inspectionalNotes->toString())->toEndWith(
        "- **[[Don't Make Me Think]]**, by Steve Krug: One.\n- **[[Deep Work]]**, by Cal Newport: Two."
    );
});

it('drops a repeated pair, keeping the first', function () {
    $pairs = [
        ['title' => 'Atomic Habits', 'author' => 'James Clear', 'note' => 'First.'],
        ['title' => 'atomic  habits by James Clear', 'author' => 'James Clear', 'note' => 'Repeat.'],
        ['title' => 'Playing to Win', 'author' => 'A. G. Lafley', 'note' => 'Other.'],
    ];
    $described = ask(describer([answerWith(inspectional(['pairsWith' => $pairs]))]), [libraryBook('Atomic Habits', 'James Clear')]);

    expect($described->inspectionalNotes->toString())
        ->toContain('First.')->toContain('Other.')->not->toContain('Repeat.');
});

it('never references a catalog title that contains brackets, so the pair keeps only what Claude sent', function () {
    $pairs = [
        ['title' => 'Atomic Habits', 'author' => 'James Clear', 'note' => 'Library.'],
        ['title' => 'Deep Work', 'author' => 'Cal Newport', 'note' => 'Outside.'],
    ];
    $described = ask(describer([answerWith(inspectional(['pairsWith' => $pairs]))]), [libraryBook('Atomic Habits [Second Edition]', 'James Clear'), libraryBook('Atomic Habits', 'James Clear')]);

    expect($described->inspectionalNotes->toString())->toContain('[[Atomic Habits]]')->not->toContain('Second Edition');

    $only = ask(describer([answerWith(inspectional(['pairsWith' => [['title' => 'Atomic Habits [Second Edition]', 'author' => 'J', 'note' => 'n.'], $pairs[1]]]))]), [libraryBook('Atomic Habits [Second Edition]')]);
    expect($only->inspectionalNotes)->toBeNull();
});

it('logs which rule rejected the inspectional notes, without the content', function () {
    Log::spy();

    ask(describer([answerWith(inspectional(['problem' => 'Visit https://secret.example now.']))]));

    Log::shouldHaveReceived('warning')->once()->withArgs(fn (string $message, array $context) => $context['title'] === 'Good Strategy Bad Strategy'
        && str_contains($context['rule'], 'problem')
        && ! str_contains(json_encode($context), 'secret.example'));
});

it('logs a warning and returns null when the reply was cut off at the token limit', function () {
    Log::spy();

    $described = ask(describer([messageResponse(['known' => true, 'summary' => 'A book.', 'categories' => [], 'inspectional' => null], 'max_tokens')]));

    expect($described)->toBeNull();
    Log::shouldHaveReceived('warning')->once()->withArgs(fn (string $message, array $context) => $context['title'] === 'Good Strategy Bad Strategy' && ($context['stopReason'] ?? null) === 'max_tokens');
});

it('asks Claude in a schema where every object is closed and lists all its properties', function () {
    $check = function (array $node, string $path) use (&$check): void {
        if (($node['type'] ?? null) === 'object') {
            expect($node['additionalProperties'] ?? null)->toBeFalse("{$path} must set additionalProperties false");
            expect(array_keys($node['properties']))->toEqualCanonicalizing($node['required'] ?? [], "{$path} must require every property");
        }
        foreach ($node['properties'] ?? [] as $name => $child) {
            $check($child, "{$path}.{$name}");
        }
        foreach ($node['anyOf'] ?? [] as $i => $branch) {
            $check($branch, "{$path}.anyOf[{$i}]");
        }
        if (isset($node['items'])) {
            $check($node['items'], "{$path}[]");
        }
    };

    $check(ClaudeDescriber::SCHEMA, 'schema');
});
