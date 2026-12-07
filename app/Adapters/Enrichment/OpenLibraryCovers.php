<?php

declare(strict_types=1);

namespace App\Adapters\Enrichment;

use Bathys\Domain\Book\Author;
use Bathys\Domain\Book\BookId;
use Bathys\Domain\Book\CoverUrl;
use Bathys\Domain\Book\Isbn;
use Bathys\Domain\Book\Title;
use Bathys\Domain\Text;
use Bathys\Ports\CoverLibrary;
use Bathys\Ports\FoundCover;
use Illuminate\Http\Client\PendingRequest;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Storage;
use Throwable;

/**
 * Finds a cover (and an ISBN) on Open Library, copies the image onto our own
 * disk, and returns the address we serve it from. We copy it so the page never
 * depends on another site being up, and so a cover can't change under us.
 *
 * Open Library asks callers to identify themselves, so every request carries a
 * User-Agent with a contact address. With no contact configured we make no
 * request at all. The contact is never logged.
 */
final class OpenLibraryCovers implements CoverLibrary
{
    private const SEARCH_URL = 'https://openlibrary.org/search.json';

    private const COVER_URL = 'https://covers.openlibrary.org/b/id/%d-L.jpg?default=false';

    private const MAX_COVER_BYTES = 2 * 1024 * 1024;

    public function __construct(
        private string $contact,
        private string $appUrl,
        private string $appVersion,
    ) {}

    public function coverFor(BookId $id, Title $title, array $authors, ?Isbn $isbn): ?FoundCover
    {
        if (trim($this->contact) === '') {
            return null;
        }

        try {
            return $this->find($id, $title, $authors, $isbn);
        } catch (Throwable $e) {
            Log::warning('Cover lookup failed.', ['book' => $id->toString(), 'exception' => $e::class]);

            return null;
        }
    }

    /**
     * @param  list<Author>  $authors
     */
    private function find(BookId $id, Title $title, array $authors, ?Isbn $isbn): ?FoundCover
    {
        $search = $this->request()->get(self::SEARCH_URL, array_filter([
            'title' => $title->toString(),
            'author' => isset($authors[0]) ? $authors[0]->toString() : null,
            'fields' => 'title,author_name,cover_i,isbn',
            'limit' => 5,
        ]));

        if (! $search->successful()) {
            return null;
        }

        $doc = $this->firstMatch($search->json('docs') ?? [], $title, $authors);
        if ($doc === null) {
            return null;
        }

        $cover = $this->request()->get(sprintf(self::COVER_URL, $doc['cover_i']));
        $bytes = $cover->body();

        if ($cover->status() !== 200
            || strlen($bytes) > self::MAX_COVER_BYTES
            || ! str_starts_with($bytes, "\xFF\xD8\xFF")) {
            return null;
        }

        $path = 'covers/'.$id->toString().'.jpg';
        Storage::disk('public')->put($path, $bytes);

        return new FoundCover(
            CoverUrl::fromString(rtrim($this->appUrl, '/').'/storage/'.$path),
            $isbn === null ? $this->isbnFrom($doc['isbn'] ?? []) : null,
        );
    }

    /**
     * The first doc with a cover whose title matches, and (when the book has
     * authors) that shares an author. Matching ignores case and spacing.
     *
     * @param  array<mixed>  $docs
     * @param  list<Author>  $authors
     * @return array<string, mixed>|null
     */
    private function firstMatch(array $docs, Title $title, array $authors): ?array
    {
        $wantedAuthors = array_map(static fn (Author $author): string => self::comparable($author->toString()), $authors);

        foreach ($docs as $doc) {
            if (! is_array($doc) || ! is_int($doc['cover_i'] ?? null) || ! is_string($doc['title'] ?? null)) {
                continue;
            }
            if (self::comparable($doc['title']) !== self::comparable($title->toString())) {
                continue;
            }
            if ($wantedAuthors !== [] && array_intersect($wantedAuthors, array_map(self::comparable(...), array_filter((array) ($doc['author_name'] ?? []), is_string(...)))) === []) {
                continue;
            }

            return $doc;
        }

        return null;
    }

    /**
     * The first entry the Isbn value object accepts, preferring a 13-digit one.
     *
     * @param  array<mixed>  $candidates
     */
    private function isbnFrom(array $candidates): ?Isbn
    {
        $accepted = [];

        foreach ($candidates as $candidate) {
            try {
                $accepted[] = [is_string($candidate) ? $candidate : '', Isbn::fromString((string) $candidate)];
            } catch (Throwable) {
                // Open Library lists junk and old numbers; skip what we cannot trust.
            }
        }

        foreach ($accepted as [$raw, $isbn]) {
            if (strlen((string) preg_replace('/\D/', '', $raw)) === 13) {
                return $isbn;
            }
        }

        return $accepted[0][1] ?? null;
    }

    private function request(): PendingRequest
    {
        return Http::timeout(15)
            ->withUserAgent('Bathys/'.$this->appVersion.' ('.$this->contact.')');
    }

    private static function comparable(string $text): string
    {
        return mb_strtolower(Text::normalize($text));
    }
}
