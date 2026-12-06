<?php

declare(strict_types=1);

namespace App\Http\Api;

use Bathys\Domain\Category\CategoryName;
use Bathys\Domain\InvalidValue;
use Illuminate\Http\Request;

/** Reads the two category write documents (NewCategoryDocument and CategoryChangeDocument) into a name. */
final class ReadsCategory extends ReadsDocument
{
    /** @throws InvalidDocument */
    public function readNew(Request $request): CategoryName
    {
        return $this->read($this->readData($request, 'categories', null), ['type', 'attributes']);
    }

    /** @throws InvalidDocument */
    public function readChange(Request $request, string $addressId): CategoryName
    {
        return $this->read($this->readData($request, 'categories', $addressId), ['type', 'id', 'attributes']);
    }

    /**
     * @param  array<string, mixed>  $data
     * @param  list<string>  $required  also the members allowed
     */
    private function read(array $data, array $required): CategoryName
    {
        $errors = $this->shapeErrors($data, $required, $required, '/data');
        $name = null;

        $attributes = $this->objectMember($data, 'attributes', '/data/attributes', $errors);
        if ($attributes !== null) {
            $errors = [...$errors, ...$this->shapeErrors($attributes, ['name'], ['name'], '/data/attributes')];

            if (array_key_exists('name', $attributes)) {
                try {
                    $name = CategoryName::fromString(is_string($attributes['name']) ? $attributes['name'] : throw new \DomainException('The name must be text.'));
                } catch (InvalidValue|\DomainException $e) {
                    $errors[] = $this->invalid('/data/attributes/name', $e->getMessage());
                }
            }
        }

        if ($errors !== []) {
            throw new InvalidDocument($errors);
        }

        // With no errors, the required name was present and valid.
        return $name ?? throw new \LogicException('A category document with no errors has a name.');
    }
}
