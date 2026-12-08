<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

/**
 * Attaches the cover of The Roofing Technology Blueprint, Ryan's own book.
 *
 * Open Library has no edition of it, so set-edition can't find a cover. Ryan
 * supplied the image on December 8, 2026 (from polarispixels.com). It was
 * converted from WebP to JPEG, resized to 400 pixels wide, and committed to
 * public/covers, like the first covers: a page never loads a cover from
 * another site (spec decision 27).
 */
return new class extends Migration
{
    private const TITLE = 'The Roofing Technology Blueprint';

    private const COVER = 'https://bathys.polarispixels.com/covers/the-roofing-technology-blueprint.jpg';

    public function up(): void
    {
        // Only a book with no cover yet is touched, so a cover set by hand
        // survives, and running this twice changes nothing.
        DB::table('books')
            ->whereRaw('lower(trim(title)) = lower(?)', [self::TITLE])
            ->whereNull('cover_url')
            ->update(['cover_url' => self::COVER, 'updated_at' => now()->utc()]);
    }

    public function down(): void
    {
        // The cover is data, not schema. Rolling back leaves it alone.
    }
};
