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
use Illuminate\Http\Client\Response;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Storage;
use Throwable;

/**
 * Finds a cover (and, when needed, an ISBN) on Open Library, copies the image onto our own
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

    private const ISBN_COVER_URL = 'https://covers.openlibrary.org/b/isbn/%s-L.jpg?default=false';

    private const EDITION_URL = 'https://openlibrary.org/books/%s.json';

    private const MAX_COVER_BYTES = 2 * 1024 * 1024;

    private const MAX_COVER_REDIRECTS = 3;

    /** Open Library's search is slow (9.6 s measured from the server on December 8, 2026). */
    public const SEARCH_TIMEOUT_SECONDS = 30;

    /** The cover and edition requests answer in well under a second. */
    public const TIMEOUT_SECONDS = 10;

    public function __construct(
        private string $contact,
        private string $appUrl,
        private string $appVersion,
    ) {}

    public function coverFor(BookId $id, Title $title, array $authors, bool $wantCover = true): ?FoundCover
    {
        // Nothing to do, and a title alone matches the wrong book too often.
        if (trim($this->contact) === '' || $authors === []) {
            return null;
        }

        try {
            return $this->find($id, $title, $authors, $wantCover);
        } catch (Throwable $e) {
            Log::warning('Cover lookup failed.', ['book' => $id->toString(), 'exception' => $e::class]);

            return null;
        }
    }

    /** Only this exact edition: no search, no fallback. */
    public function coverForIsbn(BookId $id, Isbn $isbn): ?CoverUrl
    {
        if (trim($this->contact) === '') {
            Log::warning('Cover lookup by ISBN skipped: no contact is configured.', ['book' => $id->toString()]);

            return null;
        }

        try {
            $bytes = $this->downloadCover($id, sprintf(self::ISBN_COVER_URL, $isbn->toString()));

            return $bytes === null ? null : $this->storeCover($id, $bytes);
        } catch (Throwable $e) {
            Log::warning('Cover lookup by ISBN failed.', ['book' => $id->toString(), 'exception' => $e::class]);

            return null;
        }
    }

    /**
     * Deletes only a file we stored for this book: on this app's host, under
     * /storage/covers/, named for the book id. The covers committed to the
     * repository live under public/covers and never match. It compares storage
     * paths, not whole addresses, so a cosmetic difference (a port, a query
     * string) never deletes the file $current names.
     */
    public function discardCover(BookId $id, CoverUrl $previous, CoverUrl $current): void
    {
        $path = $this->storagePath($id, $previous);

        if ($path === null || $path === $this->storagePath($id, $current)) {
            return;
        }

        try {
            Storage::disk('public')->delete($path);
        } catch (Throwable $e) {
            Log::warning('Old cover could not be deleted.', ['book' => $id->toString(), 'exception' => $e::class]);
        }
    }

    /** The path on the public disk of one of our stored covers for this book, or null for any other address. */
    private function storagePath(BookId $id, CoverUrl $cover): ?string
    {
        $parts = parse_url($cover->toString());
        $ours = strtolower((string) parse_url($this->appUrl, PHP_URL_HOST));
        $pattern = '#^/storage/(covers/'.preg_quote($id->toString(), '#').'(?:-[0-9a-f]{12})?\.jpg)\z#';

        if (strtolower($parts['host'] ?? '') !== $ours || preg_match($pattern, $parts['path'] ?? '', $match) !== 1) {
            return null;
        }

        return $match[1];
    }

    /**
     * The name includes a fingerprint of the image, so a replaced cover gets a
     * new address and a browser never shows the old picture from its cache.
     */
    private function storeCover(BookId $id, string $bytes): CoverUrl
    {
        $path = 'covers/'.$id->toString().'-'.substr(hash('sha256', $bytes), 0, 12).'.jpg';
        Storage::disk('public')->put($path, $bytes);

        return CoverUrl::fromString(rtrim($this->appUrl, '/').'/storage/'.$path);
    }

    /**
     * @param  non-empty-list<Author>  $authors
     */
    private function find(BookId $id, Title $title, array $authors, bool $wantCover): ?FoundCover
    {
        $search = $this->request(self::SEARCH_TIMEOUT_SECONDS)->get(self::SEARCH_URL, [
            'title' => $title->toString(),
            'author' => $authors[0]->toString(),
            'fields' => 'title,author_name,cover_i,cover_edition_key',
            'limit' => 5,
        ]);

        if (! $search->successful()) {
            return null;
        }

        $doc = $this->firstMatch($search->json('docs') ?? [], $title, $authors);
        if ($doc === null) {
            return null;
        }

        $coverUrl = null;
        if ($wantCover) {
            $bytes = $this->downloadCover($id, sprintf(self::COVER_URL, $doc['cover_i']));
            if ($bytes === null) {
                return null;
            }

            $coverUrl = $this->storeCover($id, $bytes);
        }

        $foundIsbn = $this->isbnOfEdition($doc['cover_edition_key'] ?? null);

        return $coverUrl === null && $foundIsbn === null ? null : new FoundCover($coverUrl, $foundIsbn);
    }

    /**
     * The JPEG bytes, or null when the cover is missing, too big, or not a JPEG.
     *
     * Open Library now answers with a redirect to the Internet Archive, and the
     * Archive redirects again to a storage host. We follow those by hand, so each
     * hop can be checked against an allow-list before we send a request to it.
     */
    private function downloadCover(BookId $id, string $url): ?string
    {
        for ($hop = 0; $hop <= self::MAX_COVER_REDIRECTS; $hop++) {
            $response = $this->request()->withOptions(['stream' => true])->get($url);

            if ($response->redirect()) {
                if ($hop === self::MAX_COVER_REDIRECTS) {
                    return $this->skipCover($id, 'too many redirects');
                }

                $url = $response->header('Location');
                if (! self::isAllowedCoverUrl($url)) {
                    return $this->skipCover($id, 'redirect to a host that is not allowed');
                }

                continue;
            }

            return $this->readCover($id, $response);
        }

        return $this->skipCover($id, 'too many redirects');
    }

    private function readCover(BookId $id, Response $response): ?string
    {
        if ($response->status() !== 200) {
            return $this->skipCover($id, 'status '.$response->status());
        }

        $declared = $response->header('Content-Length');
        if ($declared !== '' && (int) $declared > self::MAX_COVER_BYTES) {
            return $this->skipCover($id, 'too large');
        }

        // Read in chunks and stop at the cap, so a missing or false Content-Length cannot exhaust memory.
        $stream = $response->toPsrResponse()->getBody();
        $bytes = '';
        while (! $stream->eof()) {
            $bytes .= $stream->read(8192);
            if (strlen($bytes) > self::MAX_COVER_BYTES) {
                return $this->skipCover($id, 'too large');
            }
        }

        return str_starts_with($bytes, "\xFF\xD8\xFF") ? $bytes : $this->skipCover($id, 'not a JPEG');
    }

    private function skipCover(BookId $id, string $reason): null
    {
        Log::info('Cover skipped.', ['book' => $id->toString(), 'reason' => $reason]);

        return null;
    }

    /** Only https, no user info, and only Open Library's cover host or the Internet Archive. */
    private static function isAllowedCoverUrl(string $url): bool
    {
        $parts = parse_url($url);
        if ($parts === false || ($parts['scheme'] ?? '') !== 'https' || isset($parts['user']) || isset($parts['pass'])) {
            return false;
        }

        $host = strtolower($parts['host'] ?? '');

        return $host === 'covers.openlibrary.org' || $host === 'archive.org' || str_ends_with($host, '.archive.org');
    }

    /**
     * The ISBN of the edition the cover belongs to: the first valid 13-digit
     * one, else the first valid 10-digit one. Any failure means no ISBN, never
     * a lost cover.
     */
    private function isbnOfEdition(mixed $editionKey): ?Isbn
    {
        if (! is_string($editionKey) || preg_match('/^OL\d+M$/', $editionKey) !== 1) {
            return null;
        }

        try {
            $edition = $this->request()->get(sprintf(self::EDITION_URL, $editionKey));
        } catch (Throwable) {
            return null;
        }

        if (! $edition->successful()) {
            return null;
        }

        foreach (['isbn_13', 'isbn_10'] as $field) {
            foreach ((array) ($edition->json($field) ?? []) as $candidate) {
                try {
                    return Isbn::fromString((string) $candidate);
                } catch (Throwable) {
                    // Open Library lists junk and old numbers; skip what we cannot trust.
                }
            }
        }

        return null;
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

    private function request(int $timeout = self::TIMEOUT_SECONDS): PendingRequest
    {
        return Http::connectTimeout(5)->timeout($timeout)->withoutRedirecting()
            ->withUserAgent('Bathys/'.$this->appVersion.' ('.$this->contact.')');
    }

    private static function comparable(string $text): string
    {
        return mb_strtolower(Text::normalize($text));
    }
}
