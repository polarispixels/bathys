<?php

declare(strict_types=1);

namespace App\Http\Api;

use Bathys\Domain\Book\Author;
use Bathys\Domain\Book\CoverUrl;
use Bathys\Domain\Book\Isbn;
use Bathys\Domain\Book\Status;
use Bathys\Domain\Book\Title;
use Illuminate\Http\Request;

/**
 * Reads `POST /books` into the values AddBook takes. It checks the document's
 * shape itself (the contract's NewBookDocument), collects every problem, and
 * throws one InvalidDocument.
 */
final class ReadsNewBook extends ReadsDocument
{
    use ReadsBookAttributes;

    private const ATTRIBUTES = ['title', 'authors', 'isbn', 'coverUrl', 'status'];

    /**
     * @return array{title: Title, authors: list<Author>, status: Status, isbn: ?Isbn, coverUrl: ?CoverUrl}
     *
     * @throws InvalidDocument
     */
    public function read(Request $request): array
    {
        $data = $this->readData($request, 'books', null);

        $errors = $this->shapeErrors($data, ['type', 'attributes'], ['type', 'attributes'], '/data');
        $values = [];

        $attributes = $this->objectMember($data, 'attributes', '/data/attributes', $errors);
        if ($attributes !== null) {
            $errors = [
                ...$errors,
                ...$this->shapeErrors($attributes, self::ATTRIBUTES, ['title'], '/data/attributes'),
            ];
            $errors = [...$errors, ...$this->readBookAttributes(array_intersect_key($attributes, array_flip(self::ATTRIBUTES)), $values)];
        }

        if ($errors !== []) {
            throw new InvalidDocument($errors);
        }

        return [
            'title' => $values['title'],
            'authors' => $values['authors'] ?? [],
            'status' => $values['status'] ?? Status::OnShelf,
            'isbn' => $values['isbn'] ?? null,
            'coverUrl' => $values['coverUrl'] ?? null,
        ];
    }
}
