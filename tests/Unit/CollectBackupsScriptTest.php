<?php

declare(strict_types=1);

use Symfony\Component\Process\Process;

/*
 * deploy/collect-backups.sh runs on Ryan's PC. These tests run the real script
 * with stand-ins for ssh and rsync, so nothing leaves the machine.
 */

beforeEach(function () {
    $this->root = sys_get_temp_dir().'/bathys-collect-'.bin2hex(random_bytes(6));
    mkdir($this->root.'/bin', recursive: true);
    mkdir($this->root.'/drive');
    mkdir($this->root.'/server');
    touch($this->root.'/server/bathys-2026-12-17-070000.dump');

    // The stand-in rsync copies from the "server" folder; ssh only records its command.
    file_put_contents($this->root.'/bin/rsync', "#!/bin/bash\necho \"\$@\" >> \"$this->root/rsync.log\"\n[ -e \"$this->root/rsync-fails\" ] && exit 23\ncp \"$this->root\"/server/*.dump \"\${@: -1}\" 2>/dev/null || true\n");
    file_put_contents($this->root.'/bin/ssh', "#!/bin/bash\necho \"\$@\" >> \"$this->root/ssh.log\"\n");
    chmod($this->root.'/bin/rsync', 0755);
    chmod($this->root.'/bin/ssh', 0755);

    $this->collect = function (?string $destination): Process {
        $settings = $this->root.'/backups.env';
        file_put_contents($settings, "BATHYS_BACKUP_HOST=server.test\n".($destination === null ? '' : "BATHYS_BACKUP_DESTINATION=\"$destination\"\n"));
        $process = new Process(['bash', dirname(__DIR__, 2).'/deploy/collect-backups.sh'], env: [
            'PATH' => $this->root.'/bin:'.getenv('PATH'),
            'BATHYS_BACKUP_SETTINGS' => $settings,
        ]);
        $process->run();

        return $process;
    };
});

afterEach(fn () => (new Process(['rm', '-rf', $this->root]))->run());

it('copies the dumps and the covers, and tells the server they were collected', function () {
    $process = ($this->collect)($this->root.'/drive');

    expect($process->getExitCode())->toBe(0)
        ->and(glob($this->root.'/drive/*.dump'))->toHaveCount(1)
        ->and((string) file_get_contents($this->root.'/rsync.log'))->toContain('server.test:/home/forge/bathys.polarispixels.com/storage/app/backups/bathys-*.dump')->toContain('/storage/app/public/covers/')
        ->and((string) file_get_contents($this->root.'/ssh.log'))->toContain('touch')->toContain('.collected');
});

it('refuses a destination folder that does not exist, instead of creating it', function () {
    // An unplugged drive leaves an empty mount point on the Linux disk.
    $process = ($this->collect)($this->root.'/unplugged/backups');

    expect($process->getExitCode())->not->toBe(0)
        ->and($process->getErrorOutput())->toContain('does not exist')
        ->and(is_dir($this->root.'/unplugged'))->toBeFalse()
        ->and(is_file($this->root.'/ssh.log'))->toBeFalse();
});

it('does not report a collection when the copy fails or brings nothing', function (string $problem) {
    $problem === 'fails' ? touch($this->root.'/rsync-fails') : array_map(unlink(...), glob($this->root.'/server/*'));

    $process = ($this->collect)($this->root.'/drive');

    expect($process->getExitCode())->not->toBe(0)
        ->and(is_file($this->root.'/ssh.log'))->toBeFalse();
})->with(['fails', 'brings nothing']);

it('stops when no destination is set', function () {
    expect(($this->collect)(null)->getExitCode())->not->toBe(0);
});
