# Reading notes and where-to-get links

**Date:** December 7, 2026
**Spec:** decisions 32 and 33

## What Ryan asked for

"Our own cliff notes for the book": a study guide per book, deeper than the two-or-three-sentence summary, enriched a few books at a time. And on each book, links to go and get it: stores (Half Price Books, Amazon, Barnes & Noble), a library, and ebook and audiobook sources.

The notes template was worked out with Ryan on Man's Search for Meaning, shaped by Adler's four questions (what is the book about as a whole, what is said in detail and how, is it true, what of it). Spec decision 32 lists its sections.

## Reading notes

- **Domain.** A new value object, `ReadingNotes`: Markdown text, trimmed, NFC-normalized, up to 50,000 characters. Line breaks and tabs are allowed, CRLF becomes LF, other control characters and bidi controls are refused (the same rules as `Summary`, plus tabs). `Book` gains `writeNotes(?ReadingNotes)` and `readingNotes()`. `BookChanges` and `ChangeBook` carry it with a "sent" flag, like the summary, so null clears and leaving it out keeps it.
- **Persistence.** A nullable `reading_notes` text column; the mapper and the shared repository suite cover it.
- **Contract.** `BookAttributes.readingNotes` (string or null, `maxLength` 50,000), read only through the API, like the summary. The contract-limits test keeps the two limits equal.
- **MCP.** `update-book` takes `readingNotes`; an empty string or null clears it. Every tool that returns a book returns its notes. Enrichment never writes notes: they are written on request.
- **Web.** The book page gets a fifth prop, `readingNotesHtml`. It is not new data but the contract's `readingNotes` rendered on the server by `App\Http\Web\ReadingNotesRenderer` (CommonMark with GitHub tables, raw HTML stripped, unsafe links dropped, external links opening in a new tab). Rendering on the server means no new frontend dependency and one place that decides what HTML is safe. The page shows the notes below the book, under "Reading notes", with a line saying they were drafted with Claude.

The notes are public, like the rest of a book's page (spec decision 20). They hold short quotes only, as evidence for a claim, which keeps them on the right side of copyright.

**Facets stay in the text for now.** The nine-facet classification (domain, purpose, form, tradition, evidence, scale, tone, demand, era) is a section of each book's notes until a few books show which facets earn their place. Structured facets remain in Later.

## Where-to-get links

`resources/js/lib/where-to-get.ts` builds the links from the book's fields; nothing is stored. Print searches (Amazon, Barnes & Noble, Bookshop.org, WorldCat) use the ISBN when there is one, because it names that exact edition. Used copies (Half Price Books), ebooks (Kindle, Libby and OverDrive), and audiobooks (Libro.fm, Audible) search by title and first author, because those editions carry other ISBNs. A book without an ISBN uses title and author everywhere.

**Why not stored URLs or availability flags.** Hand-picked URLs break, and an "audiobook available" flag would need a lookup per book and per store, and would go stale. A search link lets the store answer at the moment Ryan clicks.

## Not in this change

- Editing notes from the web page (they are written through Claude).
- Leaving notes out of `search-books` results to keep them short. Worth doing once many books have notes.
- Structured facets and stored availability (Later).
