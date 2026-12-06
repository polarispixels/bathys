# Design: first categories, a shelf filter, and a summary for each book

**Status:** Approved by Ryan on December 6, 2026. Built in v0.14.0 by [its plan](../plans/2026-12-06-categories-and-summaries.md).
**Roadmap item:** [Phase 1, step 1f](../roadmap.md#phase-1-catalog), pulled ahead of sign-in like the book page.
**Builds on:** [the book page design](2026-12-05-book-page-design.md), [the persistence design](2026-12-05-persistence-design.md), [ADR-0008](../adr/0008-web-ui-shares-the-api-contract.md)

---

## Intent

With 49 books and their covers on the shelf, Ryan said (December 6, 2026): "as I look at these books I'm hungry for some classification and some kind of summary." Categories exist in the domain and the database, but there are none, and no screen makes them. A book has nowhere to hold a summary at all.

## Goals

1. Each book has a short summary of what it is about, shown on its page.
2. The shelf has 14 categories, and each of the 49 books is in one or two.
3. The shelf can be narrowed to one category with one tap.

## Non-goals

- Screens that add, rename, or remove categories, or edit a summary. They need sign-in, which is parked.
- Writing a summary through the API. The field is read-only in the contract until the edit screens need it.
- Grouping the shelf under category headings (Ryan chose a filter).

---

## Decisions

Product decisions are Ryan's (December 6, 2026). The rest are technical recommendations recorded here.

| # | Decision | Whose |
|---|---|---|
| 1 | **A summary says what the book is about:** two or three plain sentences, the kind of thing on a back cover. Not a personal note. | Ryan |
| 2 | **Claude drafts the first categories and summaries; Ryan approves.** He approved the category table as drafted. Where Claude could not verify what a book holds, the summary is left empty, never invented. Eight books have none. | Ryan |
| 3 | **The shelf filters by category:** a row of chips above the A to Z list. Tapping one narrows the list; tapping it again, or "All", shows everything. | Ryan |
| 4 | **The page says who wrote the summary.** Under each summary: "Summary drafted by Claude." When Ryan can edit summaries, the note must follow the truth ([#45](https://github.com/polarispixels/bathys/issues/45)). | Ryan agreed to the marking |
| 5 | **`Summary` is a value object in the core,** like `Title`: trimmed, not empty, at most 2,000 characters, no control characters except line breaks. A book has one or none. | Technical |
| 6 | **The contract gains `summary`** (string or null, at most 2,000 characters) on a book's attributes, readable only. Contract version 0.4.0. | Technical |
| 7 | **`books.summary`** is a nullable text column, added by a migration that only adds. | Technical |
| 8 | **A data migration loads the approved table,** the same way the shelf list and the covers were loaded. It creates a category only if no category has that name (ignoring case and outer spaces), links a book only if the link is missing, and sets a summary only where there is none. It never renames, unlinks, or overwrites. | Technical |
| 9 | **The filter runs in the browser.** The shelf already sends every book; 49 rows need no server round trip. The chosen category is kept in the address (`?category=<id>`) so the back button from a book page returns to the same filtered list. An id that matches no category shows all books. | Technical |
| 10 | **Chips are in name order, each with its count,** and a book's row shows its category names in small type. A category on a book's page links to the shelf filtered to it. | Technical |

## The categories

Career, Communication, Entrepreneurship, History & Family, Leadership & Management, Literature & Poetry, Money & Investing, Music, Personal Development, Productivity, Reading & Learning, Sales & Marketing, Science, Technology.

Seven books sit in two categories. Four placements are guesses from the title alone (Lead Like a Dog, Get Out of Your Own Way, When Ohio Was Blue, Not In Vain); Ryan can move them when the editing screens exist.

## Production

Merging runs both migrations on the production database. The first adds one nullable column. The second adds 14 category rows and 56 links, and sets 41 summaries. No existing value is changed, apart from `updated_at` on the 41 books that gain a summary. Ryan approved the content and asked for it to be loaded (December 6, 2026). Backups are still off ([#6](https://github.com/polarispixels/bathys/issues/6)); everything this adds can be recreated from the migration.

## Edge cases

- A book Ryan has since retitled gets no categories and no summary; nothing breaks.
- A category whose last book leaves it still shows as a chip with a count of 0. Acceptable until categories can be removed.
- Summaries are plain text, shown as text. No markup is interpreted.
