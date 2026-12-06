<?php

declare(strict_types=1);

namespace App\Http\Api;

use Bathys\Application\BookChanges;
use Bathys\Domain\Category\CategoryId;
use Bathys\Domain\InvalidValue;
use Illuminate\Http\Request;

/**
 * Reads `PATCH /books/{id}` into a BookChanges. Only the members sent are set,
 * so "not sent" and "sent as null" stay different (null clears the ISBN or the
 * cover). The id used is always the address's; the body's must only agree.
 *
 * The result also remembers the category ids in the order sent, so the
 * controller can point at the right one if a category turns out to be missing.
 */
final class ReadsBookChange extends ReadsDocument
{
    use ReadsBookAttributes;

    /** The contract's `CategoryLinkage.data.maxItems`; ContractLimitsTest keeps them equal. */
    public const MAX_CATEGORIES = 100;

    private const ATTRIBUTES = ['title', 'authors', 'isbn', 'coverUrl', 'status', 'depth'];

    /**
     * @throws InvalidDocument
     */
    public function read(Request $request, string $addressId): ReadBookChange
    {
        $data = $this->readData($request, 'books', $addressId);

        $errors = $this->shapeErrors($data, ['type', 'id', 'attributes', 'relationships'], ['type', 'id'], '/data');
        $values = [];
        $categoryIds = null;

        $attributes = $this->objectMember($data, 'attributes', '/data/attributes', $errors);
        if ($attributes !== null) {
            $errors = [
                ...$errors,
                ...$this->shapeErrors($attributes, self::ATTRIBUTES, [], '/data/attributes'),
                ...$this->readBookAttributes(array_intersect_key($attributes, array_flip(self::ATTRIBUTES)), $values),
            ];
        }

        $relationships = $this->objectMember($data, 'relationships', '/data/relationships', $errors);
        if ($relationships !== null) {
            $errors = [...$errors, ...$this->shapeErrors($relationships, ['categories'], [], '/data/relationships')];

            if (array_key_exists('categories', $relationships)) {
                $categoryIds = $this->categoryIds($relationships['categories'], $errors);
            }
        }

        if ($errors !== []) {
            throw new InvalidDocument($errors);
        }

        $changes = BookChanges::none();
        foreach ($values as $name => $value) {
            $changes = match ($name) {
                'title' => $changes->withTitle($value),
                'authors' => $changes->withAuthors($value),
                'isbn' => $changes->withIsbn($value),
                'coverUrl' => $changes->withCoverUrl($value),
                'status' => $changes->withStatus($value),
                'depth' => $changes->withDepth($value),
                default => throw new \LogicException("The attribute \"{$name}\" has no change."),
            };
        }
        if ($categoryIds !== null) {
            $changes = $changes->withCategories($categoryIds);
        }

        return new ReadBookChange($changes, $categoryIds ?? []);
    }

    /**
     * @param  list<ApiError>  $errors
     * @return list<CategoryId>|null
     */
    private function categoryIds(mixed $linkage, array &$errors): ?array
    {
        $base = '/data/relationships/categories';

        if (! $linkage instanceof \stdClass) {
            $errors[] = $this->invalid($base, 'The categories must be an object with a "data" list.');

            return null;
        }

        if (! is_array($linkage->data ?? null)) {
            $errors[] = $this->invalid("{$base}/data", 'The categories need a "data" member holding a list.');

            return null;
        }

        if (count($linkage->data) > self::MAX_CATEGORIES) {
            $errors[] = $this->invalid("{$base}/data", 'A book can be in at most '.self::MAX_CATEGORIES.' categories.');

            return null;
        }

        $ids = [];
        $ok = true;

        foreach ($linkage->data as $index => $entry) {
            $pointer = "{$base}/data/{$index}";

            if (! $entry instanceof \stdClass) {
                $errors[] = $this->invalid($pointer, 'Each category must be an object with a type and an id.');
                $ok = false;

                continue;
            }

            if (($entry->type ?? null) !== 'categories') {
                $errors[] = $this->invalid("{$pointer}/type", 'The type must be "categories".');
                $ok = false;
            }

            try {
                if (! is_string($entry->id ?? null)) {
                    throw new \DomainException('The id must be the category\'s id, as text.');
                }
                $ids[] = CategoryId::fromString($entry->id);
            } catch (InvalidValue|\DomainException $e) {
                $errors[] = $this->invalid("{$pointer}/id", $e->getMessage());
                $ok = false;
            }
        }

        return $ok ? $ids : null;
    }
}
