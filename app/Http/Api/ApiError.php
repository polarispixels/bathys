<?php

declare(strict_types=1);

namespace App\Http\Api;

/**
 * One entry in a JSON:API error document, in the shape of the contract's
 * `Error` schema. `code` is the stable word a client can switch on; `detail`
 * is for a person.
 */
final readonly class ApiError
{
    /**
     * @param  array<string, string>|null  $meta
     */
    public function __construct(
        public int $status,
        public string $code,
        public string $title,
        public ?string $detail = null,
        public ?string $pointer = null,
        public ?string $parameter = null,
        public ?array $meta = null,
    ) {}

    /**
     * @return array{status: string, code: string, title: string, detail?: string, source?: array<string, string>, meta?: array<string, string>}
     */
    public function toArray(): array
    {
        $error = ['status' => (string) $this->status, 'code' => $this->code, 'title' => $this->title];

        if ($this->detail !== null) {
            $error['detail'] = $this->detail;
        }

        $source = array_filter(['pointer' => $this->pointer, 'parameter' => $this->parameter], static fn (?string $value): bool => $value !== null);
        if ($source !== []) {
            $error['source'] = $source;
        }

        if ($this->meta !== null) {
            $error['meta'] = $this->meta;
        }

        return $error;
    }
}
