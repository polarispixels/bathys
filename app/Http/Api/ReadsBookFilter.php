<?php

declare(strict_types=1);

namespace App\Http\Api;

use Bathys\Application\BookFilter;
use Bathys\Domain\Book\Author;
use Bathys\Domain\Book\Depth;
use Bathys\Domain\Book\Status;
use Bathys\Domain\Category\CategoryId;
use Bathys\Domain\InvalidValue;
use Bathys\Domain\Text;
use Illuminate\Http\Request;

/**
 * Turns the `filter[...]` query parameters into a Status and a BookFilter.
 * Query values arrive as text, so each is converted here; a bad one is
 * reported with the parameter's name, and every bad one is reported at once.
 * A filter sent blank is ignored.
 */
final class ReadsBookFilter
{
    public const TEXT_MAX_LENGTH = 200;

    /**
     * @return array{status: Status, filter: BookFilter}
     *
     * @throws InvalidDocument
     */
    public function read(Request $request): array
    {
        $filters = $request->query('filter', []);
        if (! is_array($filters)) {
            throw new InvalidDocument([$this->invalid('filter', 'Write filters as filter[name]=value.')]);
        }

        $errors = [];
        $status = Status::OnShelf;
        $category = $depth = $author = $text = null;

        foreach (['status', 'category', 'depth', 'author', 'text'] as $name) {
            $value = $filters[$name] ?? null;

            if ($value === null || (is_string($value) && trim($value) === '')) {
                continue;
            }

            try {
                if (! is_string($value)) {
                    throw new \DomainException('Give one value, not a list.');
                }

                match ($name) {
                    'status' => $status = Status::tryFrom($value) ?? throw new \DomainException('The status must be "shelf" or "wanted".'),
                    'category' => $category = CategoryId::fromString($value),
                    'depth' => $depth = (preg_match('/\A[0-9]+\z/', $value) === 1 ? Depth::tryFrom((int) $value) : null)
                        ?? throw new \DomainException('The depth must be a whole number from 0 to 5.'),
                    'author' => $author = Author::fromString($value),
                    'text' => $text = $this->text($value),
                };
            } catch (InvalidValue|\DomainException $e) {
                $errors[] = $this->invalid("filter[{$name}]", $e->getMessage());
            }
        }

        if ($errors !== []) {
            throw new InvalidDocument($errors);
        }

        return ['status' => $status, 'filter' => new BookFilter($category, $depth, $author, $text)];
    }

    /**
     * BookFilter cleans its text and throws on bad characters. Doing the same
     * here, inside the caller's try, pins the error to filter[text] and means
     * building the filter afterwards cannot throw.
     *
     * @throws InvalidValue
     * @throws \DomainException
     */
    private function text(string $value): string
    {
        if (mb_strlen($value) > self::TEXT_MAX_LENGTH) {
            throw new \DomainException('The text can be at most '.self::TEXT_MAX_LENGTH.' characters.');
        }

        Text::normalize($value);

        return $value;
    }

    private function invalid(string $parameter, string $detail): ApiError
    {
        return new ApiError(422, 'invalid_value', 'Invalid value', $detail, parameter: $parameter);
    }
}
