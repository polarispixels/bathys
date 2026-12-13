<?php

declare(strict_types=1);

use Illuminate\Testing\TestResponse;
use PHPUnit\Framework\AssertionFailedError;
use Symfony\Component\HttpFoundation\Response;
use Tests\Support\Contract;

/*
 * The contract helper is the judge in every endpoint test, so these tests prove
 * the judge can say "no". A helper that passes everything would make every
 * endpoint test pass for the wrong reason.
 */

const API_MEDIA_TYPE = 'application/vnd.api+json';

/** @param array<string, mixed>|null $body */
function contractHelperResponse(int $status, ?array $body, string $type = API_MEDIA_TYPE): TestResponse
{
    return new TestResponse(new Response(
        $body === null ? '' : json_encode($body, JSON_THROW_ON_ERROR),
        $status,
        ['Content-Type' => $type],
    ));
}

/** @return array<string, mixed> */
function contractHelperBook(): array
{
    return ['data' => [
        'type' => 'books',
        'id' => '0199a000-0000-7000-8000-000000000001',
        'attributes' => [
            'title' => 'Walden',
            'authors' => ['Henry David Thoreau'],
            'isbn' => '9780691096100',
            'coverUrl' => null,
            'status' => 'shelf',
            'depth' => 2,
            'summary' => null,
            'readingNotes' => null,
            'inspectionalNotes' => null,
            'addedAt' => '2026-12-05T10:00:00+00:00',
        ],
        'relationships' => ['categories' => ['data' => []]],
    ]];
}

it('accepts a correct book document', function () {
    Contract::assertResponseMatches(contractHelperResponse(200, contractHelperBook()), 'showBook');
    $this->addToAssertionCount(1);
});

it('rejects a book document missing a required attribute', function () {
    $body = contractHelperBook();
    unset($body['data']['attributes']['depth']);

    expect(fn () => Contract::assertResponseMatches(contractHelperResponse(200, $body), 'showBook'))
        ->toThrow(AssertionFailedError::class, 'depth');
});

it('accepts a summary, and rejects one that is not a string or null', function () {
    $body = contractHelperBook();
    $body['data']['attributes']['summary'] = 'A woodland year.';
    Contract::assertResponseMatches(contractHelperResponse(200, $body), 'showBook');

    $body['data']['attributes']['summary'] = 7;
    expect(fn () => Contract::assertResponseMatches(contractHelperResponse(200, $body), 'showBook'))
        ->toThrow(AssertionFailedError::class, '/data/attributes/summary');
});

it('rejects an isbn that is a number', function () {
    $body = contractHelperBook();
    $body['data']['attributes']['isbn'] = 9780691096100;

    expect(fn () => Contract::assertResponseMatches(contractHelperResponse(200, $body), 'showBook'))
        ->toThrow(AssertionFailedError::class, '/data/attributes/isbn');
});

it('accepts a null isbn', function () {
    $body = contractHelperBook();
    $body['data']['attributes']['isbn'] = null;

    Contract::assertResponseMatches(contractHelperResponse(200, $body), 'showBook');
    $this->addToAssertionCount(1);
});

it('rejects a status the operation does not list', function () {
    expect(fn () => Contract::assertResponseMatches(contractHelperResponse(418, ['errors' => []]), 'showBook'))
        ->toThrow(AssertionFailedError::class, '418');
});

it('rejects a body sent with the wrong content type', function () {
    expect(fn () => Contract::assertResponseMatches(contractHelperResponse(200, contractHelperBook(), 'text/html'), 'showBook'))
        ->toThrow(AssertionFailedError::class, 'content type');
});

it('accepts a correct not-found error document', function () {
    $body = ['errors' => [['status' => '404', 'code' => 'not_found', 'title' => 'Not found']]];

    Contract::assertResponseMatches(contractHelperResponse(404, $body), 'showBook');
    $this->addToAssertionCount(1);
});

it('rejects an error whose code is outside the enum', function () {
    $body = ['errors' => [['status' => '404', 'code' => 'gone_fishing', 'title' => 'Not found']]];

    expect(fn () => Contract::assertResponseMatches(contractHelperResponse(404, $body), 'showBook'))
        ->toThrow(AssertionFailedError::class, 'code');
});

it('accepts an empty 204 and rejects a 204 with a body', function () {
    Contract::assertResponseMatches(new TestResponse(new Response('', 204)), 'removeBook');

    expect(fn () => Contract::assertResponseMatches(contractHelperResponse(204, ['x' => 1]), 'removeBook'))
        ->toThrow(AssertionFailedError::class, '204');
});

it('rejects an operation id the contract does not have', function () {
    expect(fn () => Contract::assertResponseMatches(contractHelperResponse(200, []), 'nope'))
        ->toThrow(AssertionFailedError::class, 'nope');
});

it('checks a bare value against a named schema', function () {
    Contract::assertMatchesSchema(contractHelperBook()['data'], 'BookResource');
    Contract::assertMatchesSchema(contractHelperBook(), 'BookDocument');
    $this->addToAssertionCount(1);
});

it('rejects a value missing a required member of a named schema', function () {
    $body = contractHelperBook();
    unset($body['data']['attributes']['depth']);

    expect(fn () => Contract::assertMatchesSchema($body, 'BookDocument'))
        ->toThrow(AssertionFailedError::class, 'depth');
});

it('rejects a schema name the contract does not have', function () {
    expect(fn () => Contract::assertMatchesSchema([], 'NoSuchSchema'))
        ->toThrow(AssertionFailedError::class, 'NoSuchSchema');
});
