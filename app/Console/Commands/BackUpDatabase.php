<?php

namespace App\Console\Commands;

use Bathys\Ports\BookRepository;
use Illuminate\Console\Command;
use Illuminate\Process\Exceptions\ProcessTimedOutException;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\File;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Process;
use Throwable;

/**
 * Forge runs this every night. The heartbeat is sent only when everything
 * worked, so silence is the alarm: it covers a failed dump, a PC that stopped
 * collecting, and a job that never ran at all.
 */
class BackUpDatabase extends Command
{
    protected $signature = 'bathys:backup';

    protected $description = 'Save a dump of the database, drop the oldest ones, and report in';

    public function handle(BookRepository $books): int
    {
        // An empty catalog still makes a valid dump. Thirty of them would push
        // every good one off the server.
        if ($books->all() === []) {
            $this->error('The catalog has no books, so nothing was saved.');

            return self::FAILURE;
        }

        $directory = (string) config('backup.directory');
        File::ensureDirectoryExists($directory);
        chmod($directory, 0700);

        $dump = $directory.'/bathys-'.now()->utc()->format('Y-m-d-His').'.dump';

        if (! $this->dumpTo($dump)) {
            return self::FAILURE;
        }

        $this->info('Saved '.basename($dump).' ('.File::size($dump).' bytes).');
        $this->dropOldDumps($directory);

        if (! $this->collectedLately($directory)) {
            $this->error('No computer has collected the backups in the last '.config('backup.collected_within_days').' days.');

            return self::FAILURE;
        }

        return $this->reportIn() ? self::SUCCESS : self::FAILURE;
    }

    /** Writes under a temporary name first, so a half-made dump never looks like a good one. */
    private function dumpTo(string $dump): bool
    {
        $partial = $dump.'.partial';
        $database = DB::connection()->getConfig();

        // Created empty and private before any data goes in.
        File::put($partial, '');
        chmod($partial, 0600);

        try {
            $problem = $this->runTools($partial, $database);
        } catch (ProcessTimedOutException) {
            $problem = 'It took too long.';
        }

        if ($problem !== null) {
            File::delete($partial);
            $this->error('The backup failed. '.$problem);

            return false;
        }

        File::move($partial, $dump);

        return true;
    }

    /**
     * @param  array<string, mixed>  $database
     * @return string|null what went wrong, or null when the dump is good
     */
    private function runTools(string $partial, array $database): ?string
    {
        $result = Process::timeout(300)->env(['PGPASSWORD' => (string) $database['password']])->run([
            'pg_dump',
            '--format=custom',
            '--no-password',
            '--host='.$database['host'],
            '--port='.$database['port'],
            '--username='.$database['username'],
            '--file='.$partial,
            $database['database'],
        ]);

        if ($result->successful()) {
            $result = Process::timeout(60)->run(['pg_restore', '--list', $partial]);
        }

        return $result->successful() ? null : trim($result->errorOutput());
    }

    /** Keeps the newest dumps, and any that no computer has collected yet. */
    private function dropOldDumps(string $directory): void
    {
        // The date in the name sorts them, oldest first.
        $dumps = File::glob($directory.'/bathys-*.dump');
        sort($dumps);

        $collectedAt = $this->collectedAt($directory);

        File::delete(array_filter(
            array_slice($dumps, 0, -1 * (int) config('backup.keep')),
            static fn (string $dump): bool => $collectedAt !== null && File::lastModified($dump) < $collectedAt,
        ));
    }

    private function collectedLately(string $directory): bool
    {
        $collectedAt = $this->collectedAt($directory);

        return $collectedAt !== null
            && $collectedAt >= now()->subDays((int) config('backup.collected_within_days'))->getTimestamp();
    }

    /** collect-backups.sh touches .collected after each good copy. */
    private function collectedAt(string $directory): ?int
    {
        $marker = $directory.'/.collected';

        return File::exists($marker) ? File::lastModified($marker) : null;
    }

    private function reportIn(): bool
    {
        $url = config('backup.heartbeat_url');

        if (blank($url)) {
            $this->warn('BACKUP_HEARTBEAT_URL is not set, so nobody is told if a backup is missed.');

            return true;
        }

        try {
            Http::timeout(15)->retry(3, 2000)->get($url)->throw();
        } catch (Throwable) {
            // The exception's message holds the address, and the address is a secret.
            $this->error('The backup is saved, but the heartbeat could not be sent.');

            return false;
        }

        return true;
    }
}
