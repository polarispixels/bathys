<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

/**
 * Attaches the first book covers, 31 of them.
 *
 * The images are Open Library's cover for each work, fetched once on
 * December 6, 2026 at one request a second with a contact in the User-Agent,
 * checked by eye, resized to at most 400 pixels wide, and committed to
 * public/covers. A page must never load a cover from another site (spec
 * decision 27). Six matches were dropped as wrong (an audiobook, a foreign
 * edition, a title page, a library discard sticker, too small), and twelve
 * books had no usable match, so they keep the placeholder.
 *
 * The list is frozen in this file on purpose. Editing it later changes nothing
 * for databases that already ran the migration.
 */
return new class extends Migration
{
    /**
     * The domain model holds a full https address for a cover, not a file name.
     * The files ship with the app in public/covers, so a local copy of the app
     * shows the same images from the live site.
     */
    private const BASE = 'https://bathys.polarispixels.com/covers/';

    /** @var array<string, string> title => file in public/covers */
    private const COVERS = [
        'Building a StoryBrand' => 'building-a-storybrand.jpg',
        'Get Out of Your Own Way' => 'get-out-of-your-own-way.jpg',
        'Getting Things Done' => 'getting-things-done.jpg',
        'Good to Great' => 'good-to-great.jpg',
        'How to Be a Great Boss' => 'how-to-be-a-great-boss.jpg',
        'How to Read a Book' => 'how-to-read-a-book.jpg',
        'Introduction to Jazz History' => 'introduction-to-jazz-history.jpg',
        'Love Her Wild' => 'love-her-wild.jpg',
        'Mentor to Millions' => 'mentor-to-millions.jpg',
        'Monday Morning Leadership' => 'monday-morning-leadership.jpg',
        'Principles of Building AI Agents' => 'principles-of-building-ai-agents.jpg',
        'Psychedelic Chemistry' => 'psychedelic-chemistry.jpg',
        'Raving Fans' => 'raving-fans.jpg',
        'Rich Dad Poor Dad' => 'rich-dad-poor-dad.jpg',
        'Secrets of Closing the Sale' => 'secrets-of-closing-the-sale.jpg',
        'The $100 Startup' => 'the-100-startup.jpg',
        'The 48 Laws of Power' => 'the-48-laws-of-power.jpg',
        'The Checklist Manifesto' => 'the-checklist-manifesto.jpg',
        'The Go-Giver' => 'the-go-giver.jpg',
        'The Law of Success' => 'the-law-of-success.jpg',
        'The Millionaire Next Door' => 'the-millionaire-next-door.jpg',
        'The Phoenix Project' => 'the-phoenix-project.jpg',
        'The Power of Now' => 'the-power-of-now.jpg',
        'The Private Equity Playbook' => 'the-private-equity-playbook.jpg',
        'The Quick and Easy Way to Effective Speaking' => 'the-quick-and-easy-way-to-effective-speaking.jpg',
        'The Tipping Point' => 'the-tipping-point.jpg',
        'The Traveler\'s Gift' => 'the-traveler-s-gift.jpg',
        'Think and Grow Rich' => 'think-and-grow-rich.jpg',
        'Time Management from the Inside Out' => 'time-management-from-the-inside-out.jpg',
        'What Color Is Your Parachute? for Teens' => 'what-color-is-your-parachute-for-teens.jpg',
        'What the Heck Is EOS?' => 'what-the-heck-is-eos.jpg',
    ];

    public function up(): void
    {
        $now = now()->utc();

        foreach (self::COVERS as $title => $file) {
            // Only a book with no cover yet is touched, so a cover set by hand
            // survives, and running this twice changes nothing.
            DB::table('books')
                ->whereRaw('lower(trim(title)) = lower(?)', [$title])
                ->whereNull('cover_url')
                ->update(['cover_url' => self::BASE.$file, 'updated_at' => $now]);
        }
    }

    public function down(): void
    {
        // The covers are data, not schema. Rolling back leaves them alone.
    }
};
