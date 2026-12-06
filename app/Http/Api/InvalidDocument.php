<?php

declare(strict_types=1);

namespace App\Http\Api;

/**
 * Thrown by a request reader when the request holds bad values. It carries every
 * error found, not the first, so one answer lists them all. The renderer turns
 * it into the error document.
 */
final class InvalidDocument extends \RuntimeException
{
    /**
     * @param  non-empty-list<ApiError>  $errors
     */
    public function __construct(private readonly array $errors, private readonly int $httpStatus = 422)
    {
        parent::__construct($errors[0]->detail ?? $errors[0]->title);
    }

    public static function atPointer(string $pointer, string $detail): self
    {
        return new self([new ApiError(422, 'invalid_value', 'Invalid value', $detail, pointer: $pointer)]);
    }

    /** @return non-empty-list<ApiError> */
    public function errors(): array
    {
        return $this->errors;
    }

    public function httpStatus(): int
    {
        return $this->httpStatus;
    }
}
