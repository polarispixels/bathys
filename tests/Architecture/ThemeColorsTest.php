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
            if (preg_match('#^\s*(//|/?\*)#', $line)) {
                continue; // Comments may cite issues (#123) and colors in prose.
            }

            // A hex color (#fff, #ffff, #ffffff, #ffffffff) not preceded by a word
            // character, & or # (so this.#field and &#123; pass), or a CSS color
            // function. An anchor spelled only with hex letters (#add) still
            // trips it; rename the anchor.
            if (preg_match('/(?<![\w&#])#(?:[0-9a-f]{3,4}|[0-9a-f]{6}|[0-9a-f]{8})\b|\b(?:oklch|oklab|rgba?|hsla?)\(/i', $line)) {
                $violations[] = $relative.':'.($number + 1);
            }
        }
    }

    expect($violations)->toBe([]);
});
