<?php

declare(strict_types=1);

namespace App\Http\Api;

use Illuminate\Http\Request;

/**
 * What every write reader shares: parsing the body, the JSON:API checks that
 * come before any value is looked at, and small helpers for building errors.
 *
 * The body is parsed here from its raw text, so it does not matter whether it
 * arrives as `application/vnd.api+json` or `application/json`. Objects decode
 * to stdClass and lists to arrays, so `{}` and `[]` stay different things.
 *
 * Pointers follow RFC 6901: the document root is the empty string, and a `~`
 * or `/` inside a member name is escaped.
 */
abstract class ReadsDocument
{
    /**
     * Parse the body and return the members of its `data` object, after the two
     * checks JSON:API puts first: a wrong `type`, or an `id` that differs from
     * the address, is 409 and is reported before any value is judged.
     *
     * @return array<string, mixed>
     *
     * @throws InvalidDocument
     */
    protected function readData(Request $request, string $type, ?string $addressId): array
    {
        $document = json_decode($request->getContent());

        if (json_last_error() !== JSON_ERROR_NONE || ! $document instanceof \stdClass) {
            throw InvalidDocument::atPointer('', 'The body must be a JSON object.');
        }

        if (! ($document->data ?? null) instanceof \stdClass) {
            throw InvalidDocument::atPointer('/data', 'The document needs a "data" member holding one object.');
        }

        $data = $this->members($document->data);
        $conflicts = [];

        if (array_key_exists('type', $data) && $data['type'] !== $type) {
            $conflicts[] = new ApiError(409, 'id_mismatch', 'Wrong type', "The type must be \"{$type}\".", pointer: '/data/type');
        }

        if ($addressId !== null && array_key_exists('id', $data)
            && (! is_string($data['id']) || strtolower($data['id']) !== strtolower($addressId))) {
            $conflicts[] = new ApiError(409, 'id_mismatch', 'Wrong id', 'The id must match the id in the address.', pointer: '/data/id');
        }

        if ($conflicts !== []) {
            throw new InvalidDocument($conflicts, 409);
        }

        return $data;
    }

    /**
     * The members of a decoded JSON object. The `(string)` cast is only a
     * promise to the reader: PHP turns an array key like "0" back into an int,
     * so a name read from this array's keys must be cast again where it is used.
     *
     * @return array<string, mixed>
     */
    protected function members(\stdClass $object): array
    {
        $members = [];
        foreach (get_object_vars($object) as $name => $value) {
            $members[(string) $name] = $value;
        }

        return $members;
    }

    /**
     * Errors for members that are missing or that the contract does not name.
     *
     * @param  array<string, mixed>  $members
     * @param  list<string>  $allowed
     * @param  list<string>  $required
     * @return list<ApiError>
     */
    protected function shapeErrors(array $members, array $allowed, array $required, string $pointer): array
    {
        $errors = [];

        foreach ($required as $name) {
            if (! array_key_exists($name, $members)) {
                $errors[] = $this->invalid("{$pointer}/{$name}", "The member \"{$name}\" is required.");
            }
        }

        foreach (array_keys($members) as $key) {
            $name = (string) $key;

            if (! in_array($name, $allowed, true)) {
                $errors[] = $this->invalid($pointer.'/'.$this->escape($name), 'The member '.$this->shown($name).' is not part of this API.');
            }
        }

        return $errors;
    }

    /**
     * The members of an object-valued member, or null if it is absent (a
     * required member is reported by shapeErrors) or is not an object (reported here).
     *
     * @param  array<string, mixed>  $parent
     * @param  list<ApiError>  $errors
     * @return array<string, mixed>|null
     */
    protected function objectMember(array $parent, string $name, string $pointer, array &$errors): ?array
    {
        if (! array_key_exists($name, $parent)) {
            return null;
        }

        if (! $parent[$name] instanceof \stdClass) {
            $errors[] = $this->invalid($pointer, "The member \"{$name}\" must be an object.");

            return null;
        }

        return $this->members($parent[$name]);
    }

    protected function invalid(string $pointer, string $detail): ApiError
    {
        return new ApiError(422, 'invalid_value', 'Invalid value', $detail, pointer: $pointer);
    }

    /** A pointer segment: escaped per RFC 6901, and made safe and short like any name we echo (see shown()). */
    protected function escape(string|int $name): string
    {
        return str_replace(['~', '/'], ['~0', '~1'], $this->safe((string) $name));
    }

    /**
     * A client-chosen name, quoted for an error message. The name is the
     * client's, so it must not carry line breaks (forged log lines), bidi
     * controls (text that reads differently than it is), or a megabyte.
     * Bathys\Domain\InvalidValue::quote() does this for values, but it is
     * protected and lives in the core, which the adapter does not extend.
     */
    protected function shown(string $name): string
    {
        return '"'.$this->safe($name).'"';
    }

    private function safe(string $name): string
    {
        // \p{Cc} are control characters, \p{Cf} format characters, which include the bidi overrides.
        $clean = preg_replace('/[\p{Cc}\p{Cf}]/u', '', $name) ?? '';

        return mb_strlen($clean) > 100 ? mb_substr($clean, 0, 100).'...' : $clean;
    }
}
