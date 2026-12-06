<?php

declare(strict_types=1);

namespace App\Http\Api;

use Bathys\Domain\Book\Author;
use Bathys\Domain\Book\CoverUrl;
use Bathys\Domain\Book\Depth;
use Bathys\Domain\Book\Isbn;
use Bathys\Domain\Book\Status;
use Bathys\Domain\Book\Title;
use Bathys\Domain\InvalidValue;

/**
 * Reads the `attributes` of a book document, for adding and for changing.
 * Each member is read on its own, so one bad value never hides another.
 * JSON gives us mixed values, so every member's type is checked before a value
 * object sees it; a wrong type is a 422 with a pointer, never a PHP TypeError.
 */
trait ReadsBookAttributes
{
    /** The contract's `Authors.maxItems` and `IsbnInput.maxLength`; ContractLimitsTest keeps them equal. */
    public const MAX_AUTHORS = 50;

    public const MAX_ISBN_LENGTH = 40;

    /**
     * @param  array<string, mixed>  $attributes
     * @param  array<string, mixed>  $values  filled with the good values, keyed by member name
     * @return list<ApiError>
     */
    protected function readBookAttributes(array $attributes, array &$values): array
    {
        $errors = [];

        foreach ($attributes as $name => $value) {
            $pointer = '/data/attributes/'.$this->escape($name);

            try {
                $values[$name] = match ($name) {
                    'title' => Title::fromString($this->text($value, 'The title must be text.')),
                    'authors' => $this->authors($value, $pointer, $errors),
                    'isbn' => $value === null ? null : $this->isbn($this->text($value, 'The ISBN must be text, or null for none.')),
                    'coverUrl' => $value === null ? null : CoverUrl::fromString($this->text($value, 'The cover must be a web address, or null for none.')),
                    'status' => Status::tryFrom($this->text($value, 'The status must be "shelf" or "wanted".'))
                        ?? throw new \DomainException('The status must be "shelf" or "wanted".'),
                    'depth' => is_int($value) ? (Depth::tryFrom($value) ?? throw new \DomainException('The depth must be a whole number from 0 to 5.'))
                        : throw new \DomainException('The depth must be a whole number from 0 to 5.'),
                    default => throw new \LogicException("The caller let the unknown attribute \"{$name}\" through."),
                };
            } catch (InvalidValue|\DomainException $e) {
                $errors[] = $this->invalid($pointer, $e->getMessage());
            }
        }

        // A list that failed reports its own errors; it must not also be kept as a value.
        if (isset($values['authors']) && $values['authors'] === false) {
            unset($values['authors']);
        }

        return $errors;
    }

    private function text(mixed $value, string $message): string
    {
        return is_string($value) ? $value : throw new \DomainException($message);
    }

    private function isbn(string $value): Isbn
    {
        // Isbn::fromString ignores spaces and hyphens, so without this a long run of them would be accepted.
        if (mb_strlen($value) > self::MAX_ISBN_LENGTH) {
            throw new \DomainException('The ISBN can be at most '.self::MAX_ISBN_LENGTH.' characters.');
        }

        return Isbn::fromString($value);
    }

    /**
     * @param  list<ApiError>  $errors
     * @return list<Author>|false false when any entry was bad (the errors say which)
     */
    private function authors(mixed $value, string $pointer, array &$errors): array|false
    {
        if (! is_array($value)) {
            throw new \DomainException('The authors must be a list of names.');
        }

        // One error for the list, before any entry is looked at: a long list must not make a long answer.
        if (count($value) > self::MAX_AUTHORS) {
            throw new \DomainException('A book can have at most '.self::MAX_AUTHORS.' authors.');
        }

        $authors = [];
        $ok = true;

        foreach ($value as $index => $name) {
            try {
                $authors[] = Author::fromString($this->text($name, 'An author must be text.'));
            } catch (InvalidValue|\DomainException $e) {
                $errors[] = $this->invalid("{$pointer}/{$index}", $e->getMessage());
                $ok = false;
            }
        }

        return $ok ? $authors : false;
    }
}
