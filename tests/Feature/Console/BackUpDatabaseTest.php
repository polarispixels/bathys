<?php

declare(strict_types=1);

use Illuminate\Http\Client\Factory;
use Illuminate\Http\Client\Request;
use Illuminate\Process\PendingProcess;
use Illuminate\Support\Facades\File;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Process;
use Illuminate\Support\Sleep;
use Tests\TestCase;

uses(TestCase::class);

beforeEach(function () {
    $this->directory = sys_get_temp_dir().'/bathys-backup-'.bin2hex(random_bytes(6));
    config([
        'backup.directory' => $this->directory,
        'backup.keep' => 3,
        'backup.heartbeat_url' => 'https://heartbeat.test/secret-token',
    ]);
    $this->travelTo('2026-12-17 07:00:00');
    Process::preventStrayProcesses();
    Sleep::fake();
    Http::fake(['heartbeat.test/*' => Http::response()]);
});

afterEach(fn () => File::deleteDirectory($this->directory));

/** pg_dump writes the file it is told to; pg_restore --list reads it back. */
function fakePostgresTools(int $dumpExit = 0, int $checkExit = 0): void
{
    Process::fake(function (PendingProcess $process) use ($dumpExit, $checkExit) {
        if ($process->command[0] === 'pg_restore') {
            return Process::result(exitCode: $checkExit);
        }

        foreach ($process->command as $argument) {
            if (str_starts_with($argument, '--file=')) {
                file_put_contents(substr($argument, 7), 'dump');
            }
        }

        return Process::result(exitCode: $dumpExit);
    });
}

function collectedDaysAgo(string $directory, int $days): void
{
    File::ensureDirectoryExists($directory);
    touch($directory.'/.collected', now()->subDays($days)->getTimestamp());
}

/** @return list<string> */
function dumpsIn(string $directory): array
{
    return array_map(basename(...), glob($directory.'/*') ?: []);
}

it('saves a dated dump that only its owner can read, and reports in', function () {
    fakePostgresTools();
    collectedDaysAgo($this->directory, 1);

    $this->artisan('bathys:backup')->assertSuccessful();

    expect(dumpsIn($this->directory))->toBe(['bathys-2026-12-17-070000.dump'])
        ->and(fileperms($this->directory.'/bathys-2026-12-17-070000.dump') & 0777)->toBe(0600)
        ->and(fileperms($this->directory) & 0777)->toBe(0700);
    Http::assertSent(fn (Request $request) => $request->url() === 'https://heartbeat.test/secret-token');
});

it('gives pg_dump the password through the environment, never the command line', function () {
    fakePostgresTools();
    $connection = config('database.default');
    config(["database.connections.$connection.password" => 'the-password']);

    $this->artisan('bathys:backup');

    Process::assertRan(fn (PendingProcess $process) => $process->command[0] === 'pg_dump'
        && ($process->environment['PGPASSWORD'] ?? null) === 'the-password'
        && ! str_contains(implode(' ', $process->command), 'the-password'));
});

it('keeps only the newest dumps', function () {
    fakePostgresTools();
    collectedDaysAgo($this->directory, 0);
    foreach (['13', '14', '15', '16'] as $day) {
        touch($this->directory."/bathys-2026-12-$day-070000.dump");
    }

    $this->artisan('bathys:backup')->assertSuccessful();

    expect(dumpsIn($this->directory))->toBe([
        'bathys-2026-12-15-070000.dump',
        'bathys-2026-12-16-070000.dump',
        'bathys-2026-12-17-070000.dump',
    ]);
});

it('keeps the old dumps and stays silent when the new one is bad', function (int $dumpExit, int $checkExit) {
    fakePostgresTools($dumpExit, $checkExit);
    collectedDaysAgo($this->directory, 0);
    foreach (['13', '14', '15', '16'] as $day) {
        touch($this->directory."/bathys-2026-12-$day-070000.dump");
    }

    $this->artisan('bathys:backup')->assertFailed();

    expect(dumpsIn($this->directory))->toHaveCount(4)->not->toContain('bathys-2026-12-17-070000.dump');
    Http::assertNothingSent();
})->with(['pg_dump fails' => [1, 0], 'the dump cannot be read back' => [0, 1]]);

it('keeps the dump but stays silent when nobody has collected one lately', function (?int $daysAgo) {
    fakePostgresTools();
    if ($daysAgo !== null) {
        collectedDaysAgo($this->directory, $daysAgo);
    }

    $this->artisan('bathys:backup')->assertFailed();

    expect(dumpsIn($this->directory))->toContain('bathys-2026-12-17-070000.dump');
    Http::assertNothingSent();
})->with(['never collected' => [null], 'four days ago' => [4]]);

it('does not show the heartbeat address when the ping fails', function () {
    fakePostgresTools();
    collectedDaysAgo($this->directory, 0);
    Http::swap(new Factory);
    Http::fake(['heartbeat.test/*' => Http::response(status: 500)]);

    $this->artisan('bathys:backup')
        ->doesntExpectOutputToContain('secret-token')
        ->assertFailed();
});

it('works without a heartbeat address, and says so', function () {
    fakePostgresTools();
    collectedDaysAgo($this->directory, 0);
    config(['backup.heartbeat_url' => null]);

    $this->artisan('bathys:backup')->expectsOutputToContain('BACKUP_HEARTBEAT_URL')->assertSuccessful();

    Http::assertNothingSent();
});
