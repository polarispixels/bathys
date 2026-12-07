<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

/**
 * Removes two books Ryan let go of on December 6, 2026.
 *
 * Bathys is a library for personal development and business, and these two
 * will never come up in that conversation. The spec's rule for a book that
 * leaves the shelf is to remove it (decision 17), so they are deleted, not
 * hidden. Their category links go with them (the foreign key cascades), and
 * the cover image is deleted from public/covers in the same change. The
 * Science category, which held only one of them, is removed if still empty.
 *
 * Matching is by exact title, so running this again finds nothing to remove.
 */
return new class extends Migration
{
    private const TITLES = [
        'Psychedelic Chemistry',
        'Genealogy of the David Jackson Skinner Family of Berrien County, Georgia',
    ];

    public function up(): void
    {
        DB::table('books')->whereIn('title', self::TITLES)->delete();

        // Science held only Psychedelic Chemistry. Left behind, it would show on
        // the shelf as a filter with no books. It goes only if it is still empty.
        DB::table('categories')
            ->where('name', 'Science')
            ->whereNotExists(fn ($query) => $query->from('book_category')->whereColumn('book_category.category_id', 'categories.id'))
            ->delete();
    }

    public function down(): void
    {
        // The books are data, not schema. Rolling back does not bring them back.
    }
};
