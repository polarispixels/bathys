# Design: inspectional notes on every book

**Date:** December 13, 2026
**Status:** Product behavior approved by Ryan in conversation, December 13, 2026; technical choices recommended by Claude and recorded in [ADR-0015](../adr/0015-inspectional-notes-and-book-references.md)
**Spec:** decision 35 (amends decision 32)

## What Ryan asked for

"If I ran into somebody at the bookstore who is a big fan of this book and asked what it is about, and the one thing I could learn from it, what would they say?" A summary is too thin for that, and the full study guide (Blue Ocean Strategy's notes) is too much. The full guide is what an *analytical* read gives you; this is what an *inspectional* read gives you, in Adler's terms.

The template was tried on The Checklist Manifesto and Rich Dad's Cashflow Quadrant and approved on December 13, 2026:

| Section | Required | What it holds |
|---|---|---|
| The one thing | Yes | The main idea in a sentence or two |
| The problem | Yes | The question the author set out to answer |
| Key ideas | Yes | Three to six, each a bold lead and a sentence or two |
| Keep in mind | No | Something a reader should know before trusting the book: disputed claims, dated evidence, a known controversy |
| Try this | No | One concrete action, kept general |
| Pairs with | Yes | Two to four books, library books first; others only when a real fan would mention them |

About 250 to 350 words. Public, like the rest of the page.

## Product rules (spec decision 35)

- **Every book gets inspectional notes automatically,** written by enrichment, like the summary. Enrichment only fills an empty field and leaves it empty when Claude does not know the book.
- **The whole catalog is backfilled** once this ships.
- **The page shows "Inspectional notes", then "Analytical notes".** Analytical notes are the existing reading notes, still written only on request.
- **Books named in the notes link to their pages** when they are in the library (shelf or wishlist). A book that isn't shows its title with a small "not in the library" tag, so the page points at wishlist candidates. Nothing is added to the wishlist automatically.

## How it is built

- **Domain.** A new value object, `InspectionalNotes`: Markdown, the same text rules as `ReadingNotes`, up to 10,000 characters. `Book` gains `writeInspectionalNotes(?InspectionalNotes)` and `inspectionalNotes()`. `BookChanges` and `ChangeBook` carry it with a "sent" flag, like reading notes.
- **Persistence.** A nullable `inspectional_notes` text column; the mapper and the shared repository suite cover it.
- **Contract.** `BookAttributes.inspectionalNotes` (string or null, `maxLength` 10,000), read only through the API. Neither notes attribute is required: lists (the REST list, the shelf page props, `search-books`) omit both, and single-book responses include them, so a public page and a listing never carry every book's notes. The contract-limits test keeps the limit equal to the domain's.
- **MCP.** `update-book` takes `inspectionalNotes` (empty or null clears it). `get-book` returns both kinds of notes. `search-books` leaves both out of its results and says so in its description: with notes on every book, a catalog listing would be several hundred thousand characters. The server instructions explain the two kinds of notes and the `[[Title]]` reference.
- **Book references.** In either kind of notes, `[[Exact Title]]` names another book. The renderer resolves it when the page is shown: a title in the catalog becomes a link to its page; any other title becomes the title text plus a "not in the library" tag. Matching ignores case, repeated spaces, and curly versus straight quotes. Because it resolves on every page view, a book added later turns every mention of it into a link with no notes rewritten. See ADR-0015.
- **Web.** The book page gets an `inspectionalNotesHtml` prop beside `readingNotesHtml`, both from `ReadingNotesRenderer`, which now takes the catalog's titles. The controller gets them through `ListBooks` (shelf and wishlist). The inspectional section sits below the book's details with the line "Drafted by Claude: what an inspectional read tells you, in Adler's sense." The analytical section keeps its line.
- **Enrichment.** `BookDescriber::describe()` also receives the other books in the library as `LibraryBook` entries (a `Title` and the first author, excluding the book itself); the Claude adapter formats them as "Title by Author" for the prompt. A Pairs-with title matches the catalog by `Title::matchKey` (the one rule for "the same title", shared with the renderer's lookup), also when Claude echoes "Title by Author", and a match uses the catalog's exact title. Repeated pairs are dropped. A rejected answer, or a reply cut off at the token limit, is logged as a warning with the book's title and the rule, never the content. Claude answers in the existing JSON schema, extended with a structured `inspectional` object (one thing, problem, key ideas, keep in mind, try this, pairs with). The adapter checks it (lengths, counts, no line breaks, and no brackets, angle brackets, backslashes, backticks, URLs, or addresses inside fields, so no link, image, or HTML can come from the model) and composes the Markdown itself, so every book gets the same sections and every Pairs-with title is a `[[Title]]` reference with library books first. A bad `inspectional` object is dropped on its own; the summary and categories still apply. `EnrichBook` asks Claude when any of summary, categories, or inspectional notes is missing, and fills only what is empty. Output tokens rise to 4,000 and the timeout to 60 seconds.
- **Backfill.** `php artisan bathys:enrich` counts inspectional notes as a field, so a catch-up run fills them for every book that lacks them. It runs once on production after the release.

## Not in this change

- Converting book names in existing analytical notes to `[[Title]]` references (done by hand, through `update-book`, as notes are touched).
- Structured facets (still in Later).
