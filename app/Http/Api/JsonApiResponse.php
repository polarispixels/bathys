<?php

declare(strict_types=1);

namespace App\Http\Api;

use Illuminate\Http\JsonResponse;
use Illuminate\Http\Response;

/** Every body from /api carries the JSON:API media type, so it is set in one place. */
final class JsonApiResponse
{
    public const MEDIA_TYPE = 'application/vnd.api+json';

    /**
     * @param  array<string, mixed>  $document
     * @param  array<string, string>  $headers
     */
    public static function data(array $document, int $status = 200, array $headers = []): JsonResponse
    {
        return new JsonResponse($document, $status, ['Content-Type' => self::MEDIA_TYPE, ...$headers]);
    }

    /** @param non-empty-list<ApiError> $errors */
    public static function errors(array $errors, int $status): JsonResponse
    {
        return self::data(['errors' => array_map(static fn (ApiError $error): array => $error->toArray(), $errors)], $status);
    }

    public static function noContent(): Response
    {
        return new Response('', 204);
    }
}
