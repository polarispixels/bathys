<?php

namespace App\Console\Commands;

use Bathys\Application\EnrichBook;
use Bathys\Domain\Book\Book;
use Bathys\Domain\Book\BookId;
use Bathys\Domain\InvalidId;
use Bathys\Ports\BookRepository;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\Log;
use Throwable;

class EnrichBooks extends Command
{
    protected $signature = 'bathys:enrich {id? : Enrich only this book} {--pause=1 : Seconds to wait between books}';

    protected $description = 'Fill in missing covers, ISBNs, summaries, categories, and inspectional notes, one book at a time';

    public function handle(BookRepository $books, EnrichBook $enrich): int
    {
        $targets = $this->targets($books);

        if ($targets === null) {
            $this->error('No book with that id.');

            return self::FAILURE;
        }

        $failed = false;

        foreach ($targets as $position => $book) {
            if ($position > 0) {
                sleep(max(0, (int) $this->option('pause')));
            }

            $before = self::filled($book);
            try {
                $enrich->execute($book->id());
            } catch (Throwable $e) {
                $this->line($book->title()->toString().': failed ('.$e::class.')');
                Log::warning('Enrichment failed.', ['book' => $book->id()->toString(), 'exception' => $e::class]);
                $failed = true;

                continue;
            }
            $after = $books->find($book->id());

            $gained = $after === null ? [] : array_values(array_diff(self::filled($after), $before));
            $this->line($book->title()->toString().': '.($gained === [] ? 'nothing found' : implode(', ', $gained)));
        }

        // A catch-up run tolerates a bad book; a run for one named book reports it.
        return $failed && $this->argument('id') !== null ? self::FAILURE : self::SUCCESS;
    }

    /** @return list<Book>|null null when a given id matches no book */
    private function targets(BookRepository $books): ?array
    {
        $given = $this->argument('id');

        if ($given !== null) {
            try {
                $book = $books->find(BookId::fromString((string) $given));
            } catch (InvalidId) {
                return null;
            }

            return $book === null ? null : [$book];
        }

        return array_values(array_filter($books->all(), static fn (Book $book): bool => count(self::filled($book)) < 5));
    }

    /** @return list<string> the fields the book has, in a fixed order */
    private static function filled(Book $book): array
    {
        return array_keys(array_filter([
            'cover' => $book->coverUrl() !== null,
            'ISBN' => $book->hasIsbn(),
            'summary' => $book->summary() !== null,
            'categories' => $book->categoryIds() !== [],
            'inspectional notes' => $book->inspectionalNotes() !== null,
        ]));
    }
}
