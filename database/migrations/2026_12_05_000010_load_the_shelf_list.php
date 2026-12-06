<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

/**
 * Loads the book list Ryan sent on December 5, 2026.
 *
 * One entry per title: editions and extra copies are not recorded. Shelf
 * numbers were dropped at his choice. Six titles were already on the shelf from
 * the first seed migration and are skipped, so this adds 41 books.
 *
 * The list is frozen in this file on purpose. Editing it later changes nothing
 * for databases that already ran the migration.
 */
return new class extends Migration
{
    /** @var list<array{title: string, authors: list<string>}> */
    private const BOOKS = [
        ['title' => 'Psychedelic Chemistry', 'authors' => ['Michael Valentine Smith']],
        ['title' => 'What Color Is Your Parachute? for Teens', 'authors' => ['Carol Christen', 'Richard N. Bolles']],
        ['title' => 'Introduction to Jazz History', 'authors' => ['Donald D. Megill', 'Richard S. Demory']],
        ['title' => 'What Color Is Your Parachute?', 'authors' => ['Richard N. Bolles']],
        ['title' => 'Not In Vain, Volume I', 'authors' => []],
        ['title' => 'Genealogy of the David Jackson Skinner Family of Berrien County, Georgia', 'authors' => ['Albert Jackson Skinner']],
        ['title' => "The Traveler's Gift", 'authors' => ['Andy Andrews']],
        ['title' => 'Mentor to Millions', 'authors' => ['Kevin Harrington', 'Mark Timm']],
        ['title' => 'Love Her Wild', 'authors' => ['Atticus']],
        ['title' => 'Selected Essays', 'authors' => ['Ralph Waldo Emerson']],
        ['title' => 'The Phoenix Project', 'authors' => ['Gene Kim', 'Kevin Behr', 'George Spafford']],
        ['title' => 'The Checklist Manifesto', 'authors' => ['Atul Gawande']],
        ['title' => 'Addicted to Busy', 'authors' => ['Brady Boyd']],
        ['title' => 'The Tipping Point', 'authors' => ['Malcolm Gladwell']],
        ['title' => 'Empire Builder', 'authors' => ['Adam Coffey']],
        ['title' => 'The $100 Startup', 'authors' => ['Chris Guillebeau']],
        ['title' => 'The Fred Factor 2.0', 'authors' => ['Mark Sanborn']],
        ['title' => 'Secrets of Closing the Sale', 'authors' => ['Zig Ziglar']],
        ['title' => 'The Millionaire Next Door', 'authors' => ['Thomas J. Stanley', 'William D. Danko']],
        ['title' => 'The Quick and Easy Way to Effective Speaking', 'authors' => ['Dale Carnegie']],
        ['title' => 'Principles of Building AI Agents', 'authors' => ['Sam Bhagwat']],
        ['title' => 'The Power of Now', 'authors' => ['Eckhart Tolle']],
        ['title' => 'Unlimited Power', 'authors' => ['Anthony Robbins']],
        ['title' => 'Good to Great', 'authors' => ['Jim Collins']],
        ['title' => 'The Private Equity Playbook', 'authors' => ['Adam Coffey']],
        ['title' => 'The Exit-Strategy Playbook', 'authors' => ['Adam Coffey']],
        ['title' => 'Raving Fans', 'authors' => ['Ken Blanchard', 'Sheldon Bowles']],
        ['title' => 'Time Management from the Inside Out', 'authors' => ['Julie Morgenstern']],
        ['title' => 'Getting Things Done', 'authors' => ['David Allen']],
        ['title' => "Rich Dad's Guide to Investing", 'authors' => ['Robert T. Kiyosaki']],
        ['title' => "Rich Dad's Cashflow Quadrant", 'authors' => ['Robert T. Kiyosaki']],
        ['title' => 'Rich Dad Poor Dad', 'authors' => ['Robert T. Kiyosaki']],
        ['title' => 'The Law of Success', 'authors' => ['Napoleon Hill']],
        ['title' => 'Principles: Life and Work', 'authors' => ['Ray Dalio']],
        ['title' => 'The Go-Giver', 'authors' => ['Bob Burg', 'John David Mann']],
        ['title' => 'Lead Like a Dog', 'authors' => ['Lori Thomas']],
        ['title' => 'Exponential Organizations 2.0', 'authors' => ['Salim Ismail', 'Peter H. Diamandis', 'Michael S. Malone']],
        ['title' => 'Get Out of Your Own Way', 'authors' => ['Bob McIntosh']],
        ['title' => 'The Roofing Technology Blueprint', 'authors' => ['Ryan Grissinger']],
        ['title' => 'Learning to Manage Organizational Change', 'authors' => ['Don S. Charles']],
        ['title' => 'How to Be a Great Boss', 'authors' => ['Gino Wickman', 'René Boer']],
        ['title' => 'What the Heck Is EOS?', 'authors' => ['Gino Wickman', 'Tom Bouwer']],
        ['title' => 'Traction', 'authors' => ['Gino Wickman']],
        ['title' => 'Monday Morning Leadership', 'authors' => ['David Cottrell']],
        ['title' => 'The 48 Laws of Power', 'authors' => ['Robert Greene']],
        ['title' => 'When Ohio Was Blue', 'authors' => ['Butland']],
        ['title' => 'Building a StoryBrand', 'authors' => ['Donald Miller']],
    ];

    public function up(): void
    {
        // Rows are written directly, with the columns as they stand now, for the
        // same reason as the first seed migration: a migration that called
        // today's use cases would break fresh databases when a later migration
        // changes a column. isbn, cover_url, and depth take their defaults.
        //
        // A title already in the table (any capitalization, any surrounding
        // whitespace) is skipped, so running this twice adds nothing, and no
        // existing row is changed or deleted.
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
                'status' => 'shelf',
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
