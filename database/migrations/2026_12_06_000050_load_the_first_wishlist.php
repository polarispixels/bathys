<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

/**
 * Loads the first wishlist: 20 titles Ryan sent on December 6, 2026, gathered
 * by an AI agent as a personal development library.
 *
 * Two are already on the shelf (What Color Is Your Parachute? and Getting
 * Things Done) and are skipped, so this adds 18 wanted books. Titles and
 * authors are as Ryan sent them; ISBN, cover, categories, and summary are
 * left empty for later.
 *
 * The list is frozen in this file on purpose. Editing it later changes nothing
 * for databases that already ran the migration.
 */
return new class extends Migration
{
    /** @var list<array{title: string, authors: list<string>}> */
    private const BOOKS = [
        ['title' => 'What Color Is Your Parachute?', 'authors' => ['Richard Nelson Bolles']],
        ['title' => 'The Five Major Pieces to the Life Puzzle', 'authors' => ['Jim Rohn']],
        ['title' => 'Goals!', 'authors' => ['Brian Tracy']],
        ['title' => 'The 7 Habits of Highly Effective People', 'authors' => ['Stephen R. Covey']],
        ['title' => 'First Things First', 'authors' => ['Stephen R. Covey', 'A. Roger Merrill', 'Rebecca R. Merrill']],
        ['title' => 'Managing Oneself', 'authors' => ['Peter Drucker']],
        ['title' => 'Man’s Search for Meaning', 'authors' => ['Viktor Frankl']],
        ['title' => 'Flourish', 'authors' => ['Martin Seligman']],
        ['title' => 'Designing Your Life', 'authors' => ['Bill Burnett', 'Dave Evans']],
        ['title' => 'Living Forward', 'authors' => ['Michael Hyatt', 'Daniel Harkavy']],
        ['title' => 'Atomic Habits', 'authors' => ['James Clear']],
        ['title' => 'Getting Things Done', 'authors' => ['David Allen']],
        ['title' => 'Essentialism', 'authors' => ['Greg McKeown']],
        ['title' => 'Deep Work', 'authors' => ['Cal Newport']],
        ['title' => 'From Strength to Strength', 'authors' => ['Arthur C. Brooks']],
        ['title' => 'The Good Life', 'authors' => ['Robert Waldinger', 'Marc Schulz']],
        ['title' => 'Meditations', 'authors' => ['Marcus Aurelius']],
        ['title' => 'Nicomachean Ethics', 'authors' => ['Aristotle']],
        ['title' => 'Awaken the Giant Within', 'authors' => ['Tony Robbins']],
        ['title' => 'Motivation and Personality', 'authors' => ['Abraham Maslow']],
    ];

    public function up(): void
    {
        // Rows are written directly, with the columns as they stand now, for the
        // same reason as the shelf list: a migration that called today's use
        // cases would break fresh databases when a later migration changes a
        // column. A title already in the catalog, on the shelf or wanted (any
        // capitalization, any surrounding whitespace), is skipped, so running
        // this twice adds nothing and no existing row changes.
        $now = now()->utc();

        foreach (self::BOOKS as $entry) {
            $exists = DB::table('books')
                ->whereRaw('lower(trim(title)) = lower(?)', [trim($entry['title'])])
                ->exists();

            if ($exists) {
                continue;
            }

            DB::table('books')->insert([
                'id' => (string) Str::uuid7(),
                'title' => $entry['title'],
                'authors' => json_encode($entry['authors'], JSON_UNESCAPED_UNICODE),
                'status' => 'wanted',
                'added_at' => $now->format('Y-m-d H:i:sP'),
                'created_at' => $now,
                'updated_at' => $now,
            ]);
        }
    }

    public function down(): void
    {
        // The books are data, not schema. Rolling back leaves them alone.
    }
};
