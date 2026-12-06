<?php

declare(strict_types=1);

namespace Tests\Support;

use Illuminate\Testing\TestResponse;
use Opis\JsonSchema\Errors\ErrorFormatter;
use Opis\JsonSchema\Validator;
use PHPUnit\Framework\Assert;
use Symfony\Component\Yaml\Yaml;

/**
 * Checks a response against contracts/openapi.yaml, which wins over the code
 * (ADR-0005). The contract is the judge: this class reads it, never copies it.
 *
 * How it works, in short: OpenAPI 3.1 schemas are JSON Schema 2020-12, which
 * opis/json-schema implements. The whole contract is registered with opis as
 * one document under a made-up address, so a `$ref` to `#/components/schemas/X`
 * anywhere inside it resolves normally. To check a response, we find its
 * schema's place in the document and validate the body against a `$ref` to it.
 */
final class Contract
{
    private const BASE = 'https://bathys.test/openapi';

    private const MEDIA_TYPE = 'application/vnd.api+json';

    /** @var array<string, mixed>|null */
    private static ?array $document = null;

    private static ?Validator $validator = null;

    public static function assertResponseMatches(TestResponse $response, string $operationId): void
    {
        $operation = self::operationPath($operationId);
        $status = (string) $response->getStatusCode();
        $responses = self::at(self::$document ?? [], [...$operation, 'responses']);

        Assert::assertIsArray($responses, "Operation {$operationId} lists no responses.");
        Assert::assertArrayHasKey(
            $status,
            $responses,
            "The contract does not list status {$status} for {$operationId} (it lists: ".implode(', ', array_keys($responses)).').',
        );

        $pointer = [...$operation, 'responses', $status];
        $resolved = self::followRef($pointer);
        $content = self::at(self::$document ?? [], [...$resolved, 'content']);

        if ($content === null) {
            Assert::assertSame('', $response->getContent(), "The contract gives {$operationId} {$status} no body, but the response has one.");

            return;
        }

        $type = strtolower(trim(explode(';', (string) $response->headers->get('Content-Type'))[0]));
        Assert::assertSame(self::MEDIA_TYPE, $type, 'The content type must be '.self::MEDIA_TYPE.", got \"{$type}\".");

        $schemaPointer = [...$resolved, 'content', self::MEDIA_TYPE, 'schema'];
        $body = json_decode((string) $response->getContent(), false);
        Assert::assertTrue(json_last_error() === JSON_ERROR_NONE, 'The response body is not JSON: '.json_last_error_msg());

        $result = self::validator()->validate($body, (object) ['$ref' => self::BASE.'#'.self::fragment($schemaPointer)]);

        if (! $result->isValid()) {
            $lines = [];
            foreach ((new ErrorFormatter)->formatKeyed($result->error()) as $path => $messages) {
                $lines[] = ($path === '' || $path === '/' ? '(body)' : $path).': '.implode('; ', (array) $messages);
            }

            Assert::fail("The {$status} response for {$operationId} does not match the contract:\n".implode("\n", $lines));
        }
    }

    /**
     * Checks any value (for example an Inertia page prop, which is not an HTTP
     * response) against `#/components/schemas/<name>`.
     */
    public static function assertMatchesSchema(mixed $value, string $schemaName): void
    {
        self::load();

        Assert::assertIsArray(
            self::at(self::$document ?? [], ['components', 'schemas', $schemaName]),
            "The contract has no schema named \"{$schemaName}\".",
        );

        // Opis wants objects, not arrays, so the value makes a round trip through JSON.
        $data = json_decode((string) json_encode($value), false);
        $pointer = ['components', 'schemas', $schemaName];
        $result = self::validator()->validate($data, (object) ['$ref' => self::BASE.'#'.self::fragment($pointer)]);

        if (! $result->isValid()) {
            $lines = [];
            foreach ((new ErrorFormatter)->formatKeyed($result->error()) as $path => $messages) {
                $lines[] = ($path === '' || $path === '/' ? '(value)' : $path).': '.implode('; ', (array) $messages);
            }

            Assert::fail("The value does not match schema {$schemaName}:\n".implode("\n", $lines));
        }
    }

    private static function validator(): Validator
    {
        if (self::$validator === null) {
            self::load();
            // Opis wants objects, not arrays, so the parsed YAML makes a round trip through JSON.
            $raw = json_decode((string) json_encode(self::$document), false);

            $validator = new Validator;
            $validator->resolver()?->registerRaw($raw, self::BASE);
            self::$validator = $validator;
        }

        return self::$validator;
    }

    private static function load(): void
    {
        self::$document ??= Yaml::parseFile(dirname(__DIR__, 2).'/contracts/openapi.yaml');
    }

    /** @return list<string> The path to the operation in the document, as keys. */
    private static function operationPath(string $operationId): array
    {
        self::load();

        foreach (self::$document['paths'] ?? [] as $path => $item) {
            foreach ($item as $method => $operation) {
                if (is_array($operation) && ($operation['operationId'] ?? null) === $operationId) {
                    return ['paths', (string) $path, (string) $method];
                }
            }
        }

        Assert::fail("The contract has no operation with the id \"{$operationId}\".");
    }

    /**
     * If the node at $pointer is a `$ref` to somewhere else in the document
     * (the shared `components/responses`), follow it; the new place is returned.
     *
     * @param  list<string>  $pointer
     * @return list<string>
     */
    private static function followRef(array $pointer): array
    {
        $node = self::at(self::$document ?? [], $pointer);

        if (is_array($node) && isset($node['$ref'])) {
            Assert::assertStringStartsWith('#/', $node['$ref']);

            return array_map(
                static fn (string $part): string => str_replace(['~1', '~0'], ['/', '~'], $part),
                explode('/', substr($node['$ref'], 2)),
            );
        }

        return $pointer;
    }

    /**
     * @param  array<array-key, mixed>  $node
     * @param  list<string>  $pointer
     */
    private static function at(array $node, array $pointer): mixed
    {
        foreach ($pointer as $key) {
            if (! is_array($node) || ! array_key_exists($key, $node)) {
                return null;
            }
            $node = $node[$key];
        }

        return $node;
    }

    /** @param list<string> $pointer */
    private static function fragment(array $pointer): string
    {
        return '/'.implode('/', array_map(
            static fn (string $part): string => rawurlencode(str_replace(['~', '/'], ['~0', '~1'], $part)),
            $pointer,
        ));
    }
}
