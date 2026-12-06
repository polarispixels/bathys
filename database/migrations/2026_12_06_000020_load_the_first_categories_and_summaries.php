<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

/**
 * Loads the first 14 categories, links the 49 books to them, and sets 41
 * summaries. Ryan approved the table on December 6, 2026.
 *
 * Claude drafted the summaries. Where it could not verify what a book holds,
 * the summary is null on purpose (8 books), never invented.
 *
 * It only adds. A category is created only if none has that name (ignoring case
 * and outer spaces), a link only if it is missing, and a summary only where the
 * book has none. Nothing is renamed, unlinked, or overwritten, so running it
 * twice changes nothing.
 *
 * The data is frozen in this file on purpose. Editing it later changes nothing
 * for databases that already ran the migration.
 */
return new class extends Migration
{
    /**
     * Single-quoted on purpose: a title like "The $100 Startup" must not be
     * read as a variable.
     *
     * @var list<array{title: string, categories: list<string>, summary: ?string}>
     */
    private const BOOKS = [

        ['title' => 'Addicted to Busy', 'categories' => ['Productivity'], 'summary' => 'A pastor\'s case against constant hurry. Brady Boyd argues that a crowded schedule wears down faith, health, and family, and that regular rest and Sabbath are a discipline to practice, not a reward to earn.'],
        ['title' => 'Building a StoryBrand', 'categories' => ['Sales & Marketing', 'Communication'], 'summary' => 'A seven-part framework for writing marketing that people understand. Donald Miller treats the customer as the hero of a story and the company as the guide, and shows how to turn that into a clear message for a website, a pitch, or an email.'],
        ['title' => 'Empire Builder', 'categories' => ['Entrepreneurship'], 'summary' => 'Adam Coffey\'s guide to growing a company on purpose, written from his years running private-equity-backed businesses. It covers building a plan, growing by acquisition, and preparing the company and its owner for a sale.'],
        ['title' => 'Exponential Organizations 2.0', 'categories' => ['Entrepreneurship', 'Technology'], 'summary' => 'An updated look at companies that grow far faster than their size would suggest. The authors describe the traits those organizations share, starting with a large purpose and the use of technology and outside communities in place of owned assets and staff.'],
        ['title' => 'Genealogy of the David Jackson Skinner Family of Berrien County, Georgia', 'categories' => ['History & Family'], 'summary' => null],
        ['title' => 'Get Out of Your Own Way', 'categories' => ['Personal Development'], 'summary' => null],
        ['title' => 'Getting Things Done', 'categories' => ['Productivity'], 'summary' => 'David Allen\'s method for keeping track of everything you have agreed to do. Get every commitment out of your head and into a trusted system, decide the next physical action for each, and review the lists weekly so your attention is free for the work in front of you.'],
        ['title' => 'Good to Great', 'categories' => ['Leadership & Management'], 'summary' => 'A study of companies that moved from average results to sustained outperformance, and what set them apart. Jim Collins points to humble, determined leaders, getting the right people in place before choosing a direction, and steady discipline around one thing the company can do best.'],
        ['title' => 'How to Be a Great Boss', 'categories' => ['Leadership & Management'], 'summary' => 'A short, practical book from the makers of EOS on leading and managing people. It sets out what a boss owes a team: clear roles, clear expectations, regular conversations, and honest decisions about whether each person fits their seat.'],
        ['title' => 'How to Read a Book', 'categories' => ['Reading & Learning'], 'summary' => 'The classic guide to reading for understanding. Adler and Van Doren describe four levels of reading, from elementary through inspectional and analytical to syntopical, and give rules for each. Bathys takes its depth levels from this book.'],
        ['title' => 'Introduction to Jazz History', 'categories' => ['Music'], 'summary' => 'A college textbook that follows jazz from its roots through its major styles and players, with listening guides to recordings from each period.'],
        ['title' => 'Lead Like a Dog', 'categories' => ['Leadership & Management'], 'summary' => null],
        ['title' => 'Learning to Manage Organizational Change', 'categories' => ['Leadership & Management'], 'summary' => null],
        ['title' => 'Love Her Wild', 'categories' => ['Literature & Poetry'], 'summary' => 'The first collection from the poet known as Atticus: short poems and epigrams on love, longing, and adventure, set beside black-and-white photographs.'],
        ['title' => 'Mentor to Millions', 'categories' => ['Entrepreneurship'], 'summary' => 'Told through the mentoring relationship between investor Kevin Harrington and entrepreneur Mark Timm. Its argument is that success in business is worth little without success at home, and that both improve with a mentor and a deliberate plan.'],
        ['title' => 'Monday Morning Leadership', 'categories' => ['Leadership & Management'], 'summary' => 'A short fable about a struggling manager who meets a mentor on eight Monday mornings. Each session leaves one plain lesson about responsibility, hiring, priorities, and leading people.'],
        ['title' => 'Not In Vain, Volume I', 'categories' => ['History & Family'], 'summary' => null],
        ['title' => 'Principles of Building AI Agents', 'categories' => ['Technology'], 'summary' => 'A short primer for engineers on building software agents with large language models. It covers choosing a model, writing prompts, giving an agent tools and memory, chaining steps into workflows, retrieval, and testing what you built.'],
        ['title' => 'Principles: Life and Work', 'categories' => ['Personal Development'], 'summary' => 'Ray Dalio sets out the rules he developed while building Bridgewater Associates. The first half is about making decisions in life: face reality, learn from mistakes, seek out thoughtful disagreement. The second applies the same ideas to running an organization.'],
        ['title' => 'Psychedelic Chemistry', 'categories' => ['Science'], 'summary' => 'A 1970s underground reference on the chemistry of psychedelic compounds, describing their structures and laboratory syntheses.'],
        ['title' => 'Raving Fans', 'categories' => ['Sales & Marketing'], 'summary' => 'A business fable about customer service. A new manager learns three steps: decide what you want the customer\'s experience to be, find out what the customer wants, and deliver a little more than you promised, every time.'],
        ['title' => 'Rich Dad Poor Dad', 'categories' => ['Money & Investing'], 'summary' => 'Robert Kiyosaki contrasts the money lessons of two father figures. The core idea is to buy assets that produce income instead of liabilities that drain it, and to learn about money instead of relying on a paycheck alone.'],
        ['title' => 'Rich Dad\'s Cashflow Quadrant', 'categories' => ['Money & Investing'], 'summary' => 'The follow-up to Rich Dad Poor Dad. Kiyosaki sorts earners into four groups (employee, self-employed, business owner, investor) and argues that financial freedom comes from moving toward the last two.'],
        ['title' => 'Rich Dad\'s Guide to Investing', 'categories' => ['Money & Investing'], 'summary' => 'Kiyosaki on how wealthy investors think. He argues that the best investments go to people who build businesses and understand deals, and lays out a path from saving money to owning assets.'],
        ['title' => 'Secrets of Closing the Sale', 'categories' => ['Sales & Marketing'], 'summary' => 'Zig Ziglar\'s handbook of selling. It mixes dozens of specific closes with stories and his view that selling well means believing in the product and helping the buyer decide.'],
        ['title' => 'Selected Essays', 'categories' => ['Literature & Poetry'], 'summary' => 'A selection of Ralph Waldo Emerson\'s essays, the central writings of American Transcendentalism, on self-reliance, nature, and the life of the mind.'],
        ['title' => 'The $100 Startup', 'categories' => ['Entrepreneurship'], 'summary' => 'Chris Guillebeau profiles people who built a real income from a small business started with very little money. The lesson is to find where a skill you have meets something people will pay for, and to launch quickly.'],
        ['title' => 'The 48 Laws of Power', 'categories' => ['Personal Development'], 'summary' => 'Robert Greene distills three thousand years of history into forty-eight rules about gaining, keeping, and defending against power, each illustrated with stories of rulers, courtiers, and con artists.'],
        ['title' => 'The Checklist Manifesto', 'categories' => ['Leadership & Management', 'Productivity'], 'summary' => 'Surgeon Atul Gawande argues that modern work has grown too complex for memory and expertise alone. Drawing on surgery, aviation, and construction, he shows how a short, well-made checklist prevents avoidable failures.'],
        ['title' => 'The Exit-Strategy Playbook', 'categories' => ['Entrepreneurship'], 'summary' => 'Adam Coffey\'s guide for owners who plan to sell a business. It walks through preparing the company, understanding buyers and valuation, and what happens during and after the sale.'],
        ['title' => 'The Fred Factor 2.0', 'categories' => ['Leadership & Management'], 'summary' => null],
        ['title' => 'The Go-Giver', 'categories' => ['Sales & Marketing'], 'summary' => 'A parable about an ambitious salesman who learns five laws of success from a series of mentors. Its claim is that putting other people\'s interests first, and giving more in value than you take in payment, is what leads to results.'],
        ['title' => 'The Law of Success', 'categories' => ['Personal Development'], 'summary' => 'Napoleon Hill\'s original course, in sixteen lessons, on the habits he found in successful people: a definite aim, self-confidence, initiative, and working with a group of allies he calls the master mind. Think and Grow Rich grew out of it.'],
        ['title' => 'The Millionaire Next Door', 'categories' => ['Money & Investing'], 'summary' => 'A study of who is actually wealthy in America. Stanley and Danko found that most millionaires live well below their means, avoid status spending, and build wealth slowly through saving, investing, and owning businesses.'],
        ['title' => 'The Phoenix Project', 'categories' => ['Leadership & Management', 'Technology'], 'summary' => 'A novel about an IT manager handed a failing project and ninety days to fix it. Through the story it teaches the ideas behind DevOps: see the work as a flow, shorten feedback loops, limit work in progress, and keep learning.'],
        ['title' => 'The Power of Now', 'categories' => ['Personal Development'], 'summary' => 'Eckhart Tolle\'s guide to living in the present moment. He argues that most suffering comes from identifying with the stream of thought about past and future, and teaches ways to notice it and step back.'],
        ['title' => 'The Private Equity Playbook', 'categories' => ['Entrepreneurship', 'Money & Investing'], 'summary' => 'Adam Coffey explains how private equity works for the owners and executives it affects: how firms buy and grow companies, what they expect from management, and how a business leader can work with them.'],
        ['title' => 'The Quick and Easy Way to Effective Speaking', 'categories' => ['Communication'], 'summary' => 'Dale Carnegie\'s course on public speaking. Speak about what you have earned the right to talk about, be eager to share it, and practice; the book gives methods for preparing, opening, and holding an audience.'],
        ['title' => 'The Roofing Technology Blueprint', 'categories' => ['Entrepreneurship', 'Technology'], 'summary' => null],
        ['title' => 'The Tipping Point', 'categories' => ['Sales & Marketing'], 'summary' => 'Malcolm Gladwell on how ideas, products, and behaviors spread like epidemics. He credits a few well-connected kinds of people, a message that sticks, and the power of context for the moment a trend tips.'],
        ['title' => 'The Traveler\'s Gift', 'categories' => ['Personal Development'], 'summary' => 'A novel about a man at his lowest point who is sent through time to meet seven historical figures. Each gives him one decision for a successful life, beginning with taking responsibility for his own past.'],
        ['title' => 'Think and Grow Rich', 'categories' => ['Personal Development'], 'summary' => 'Napoleon Hill\'s 1937 classic, drawn from his interviews with successful people of his day. It sets out thirteen principles, beginning with a burning desire and a definite purpose, for turning a goal into its result.'],
        ['title' => 'Time Management from the Inside Out', 'categories' => ['Productivity'], 'summary' => 'Julie Morgenstern applies her organizing method to time. You study how you actually work, design a schedule around your own goals and habits, and treat the day like a closet with limited space where every task needs a place.'],
        ['title' => 'Traction', 'categories' => ['Leadership & Management', 'Entrepreneurship'], 'summary' => 'Gino Wickman\'s manual for the Entrepreneurial Operating System. It gives a small company tools for six areas (vision, people, data, issues, process, and traction) so the leadership team agrees on where it is going and how it gets there.'],
        ['title' => 'Unlimited Power', 'categories' => ['Personal Development'], 'summary' => 'Tony Robbins\'s first book. It teaches that results follow from the state you put yourself in and the beliefs you hold, and gives techniques, many from neuro-linguistic programming, for changing both.'],
        ['title' => 'What Color Is Your Parachute?', 'categories' => ['Career'], 'summary' => 'The long-running job hunter\'s manual, revised yearly for decades. Richard Bolles argues that the best searches begin with a careful inventory of your own skills and interests, and go around the usual want ads and resumes to the people who can hire you.'],
        ['title' => 'What Color Is Your Parachute? for Teens', 'categories' => ['Career'], 'summary' => 'The Parachute approach adapted for teenagers. It helps a young reader discover their interests and skills and connect them to choices about school, college, and first jobs.'],
        ['title' => 'What the Heck Is EOS?', 'categories' => ['Leadership & Management'], 'summary' => 'A short explanation of the Entrepreneurial Operating System written for employees, not owners. It describes the tools a company running on EOS uses, such as the weekly meeting, quarterly priorities, and the scorecard, and what they ask of each person.'],
        ['title' => 'When Ohio Was Blue', 'categories' => ['History & Family'], 'summary' => null],
    ];

    public function up(): void
    {
        $now = now()->utc();

        // Category ids by lower-cased name, filled as categories are found or made.
        $categoryIds = [];

        foreach (self::BOOKS as $entry) {
            $bookId = DB::table('books')
                ->whereRaw('lower(trim(title)) = lower(?)', [trim($entry['title'])])
                ->value('id');

            // A book that was retitled or removed gets nothing; nothing breaks.
            if ($bookId === null) {
                continue;
            }

            foreach ($entry['categories'] as $name) {
                $key = mb_strtolower(trim($name));
                $categoryIds[$key] ??= $this->categoryId($name, $now);

                DB::table('book_category')->insertOrIgnore([
                    'book_id' => $bookId,
                    'category_id' => $categoryIds[$key],
                ]);
            }

            if ($entry['summary'] !== null) {
                DB::table('books')
                    ->where('id', $bookId)
                    ->whereNull('summary')
                    ->update(['summary' => $entry['summary'], 'updated_at' => $now]);
            }
        }
    }

    public function down(): void
    {
        // The categories and summaries are data, not schema. Rolling back leaves them alone.
    }

    private function categoryId(string $name, DateTimeInterface $now): string
    {
        $existing = DB::table('categories')
            ->whereRaw('lower(trim(name)) = lower(?)', [trim($name)])
            ->orderBy('created_at')
            ->orderBy('id')
            ->value('id');

        if ($existing !== null) {
            return $existing;
        }

        $id = (string) Str::uuid7();
        DB::table('categories')->insert([
            'id' => $id,
            'name' => $name,
            'created_at' => $now,
            'updated_at' => $now,
        ]);

        return $id;
    }
};
