<?php

declare(strict_types=1);

// The cover images ship with the app (spec decision 27). Keep them small and plainly named.

it('keeps only small JPEG files with plain names in public/covers', function () {
    $files = glob(__DIR__.'/../../public/covers/*');

    expect($files)->not->toBeEmpty();

    foreach ($files as $file) {
        expect(basename($file))->toMatch('/^[a-z0-9-]+\.jpg$/')
            ->and(filesize($file))->toBeLessThan(100 * 1024)
            ->and(file_get_contents($file, false, null, 0, 3))->toBe("\xFF\xD8\xFF");
    }
});
