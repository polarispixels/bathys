<?php

declare(strict_types=1);

/*
 * ADR-0012, made executable: colors live in resources/css/app.css under role
 * names (primary, background, ...). A raw hex value in a page or component is
 * a color the next palette change would miss.
 *
 * Excluded: generated code and the vendored shadcn primitives in components/ui.
 */

it('keeps raw hex colors out of pages and components', function () {
    $root = dirname(__DIR__, 2).'/resources/js';
    $excluded = ['components/ui/', 'types/api.d.ts', 'actions/', 'routes/', 'wayfinder/'];
    $violations = [];

    $files = new RecursiveIteratorIterator(new RecursiveDirectoryIterator($root, FilesystemIterator::SKIP_DOTS));

    foreach ($files as $file) {
        $relative = substr($file->getPathname(), strlen($root) + 1);

        if (! preg_match('/\.tsx?$/', $relative)) {
            continue;
        }

        foreach ($excluded as $prefix) {
            if (str_starts_with($relative, $prefix)) {
                continue 2;
            }
        }

        foreach (file($file->getPathname()) as $number => $line) {
            if (preg_match('/#[0-9a-fA-F]{3}(?:[0-9a-fA-F]{3}(?:[0-9a-fA-F]{2})?)?\b/', $line)) {
                $violations[] = $relative.':'.($number + 1);
            }
        }
    }

    expect($violations)->toBe([]);
});
