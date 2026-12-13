# Plan: inspectional notes on every book (v0.22.0)

Design: [`docs/designs/2026-12-13-inspectional-notes-design.md`](../designs/2026-12-13-inspectional-notes-design.md). ADR: [0015](../adr/0015-inspectional-notes-and-book-references.md). Branch: `feat/inspectional-notes`.

## Global Constraints

- The dependency rule: `core/` imports no `Illuminate\`, `App\`, `League\`, or `Anthropic\`.
- Contract first: `contracts/openapi.yaml` changes before the resource does; regenerate types with `npm run contract:types`.
- Test first. Tests make zero external calls (Claude through a fake transporter, other tests bind fake ports).
- Enrichment only fills empty fields.
- Plain writing, no em dashes, in code comments, copy, and docs.
- `composer ci:check` must pass before each commit, run alone, never piped.

## Review Focus

- Text from Claude and from MCP clients reaches the page only through the renderer (raw HTML stripped, unsafe links dropped); `[[Title]]` output is escaped.
- A bad inspectional answer never blocks the summary or categories, and never breaks an add.
- `reviewer`, and `security-reviewer` (external input rendered on a public page).

### Task 1: The field, end to end (implementer)

- `core/Domain/Book/InspectionalNotes.php` (+ `InvalidInspectionalNotes`): same rules as `ReadingNotes`, `MAX_LENGTH` 10,000. Share the text checks with `ReadingNotes` if that stays clear; don't duplicate a regex in two places without reason.
- `Book`: `writeInspectionalNotes(?InspectionalNotes)`, `inspectionalNotes()`, constructor/reconstitution. `BookChanges`/`ChangeBook`: carried with a "sent" flag like reading notes.
- Migration: nullable `inspectional_notes` text column on books. `BookRecord`, `BookMapper`, the shared repository suite.
- Contract: `InspectionalNotes` schema (string or null, maxLength 10,000, description mentions `[[Title]]` references and that it is read only here), required in `BookAttributes`. Also mention `[[Title]]` in the `ReadingNotes` description. `BookResource`, contract-limits test, `npm run contract:types`.
- MCP `update-book`: `inspectionalNotes` (empty or null clears). `search-books`: leave `readingNotes` and `inspectionalNotes` out of each book's attributes, and say so in its description ("use get-book for a book's notes"). `BathysServer` instructions: inspectional notes are written automatically for every book and can be rewritten with update-book; analytical notes (`readingNotes`) only when Ryan asks; name other books as `[[Exact Title]]` using the catalog's title.
- Tests: Core value object and `Book`; mapper/repository; resource/contract; MCP update and search.

### Task 2: Book references and the page (implementer)

- `ReadingNotesRenderer`: a League CommonMark inline parser for `[[Title]]` (no brackets or line breaks inside, up to 200 characters). Render takes the notes plus a title-to-id lookup. Match: lowercase, curly quotes to straight, collapse whitespace, trim. Found: a link to `/books/{id}` (internal, same tab). Not found: the title text followed by `<span class="...">not in the library</span>` (small, muted; confirm the Tailwind classes survive `npm run build`). All text escaped.
- `BookPageController`: builds the lookup from `ListBooks` (shelf and wanted) only when the book has notes; adds `inspectionalNotesHtml`.
- `book.tsx`: "Inspectional notes" section below the book details, line "Drafted by Claude: what an inspectional read tells you, in Adler's sense."; the reading notes section is retitled "Analytical notes" (keep its line). Both use the same prose styling.
- Tests: renderer (link, not-found tag, case/quote/space matching, escaping, unsafe input stays stripped, works in tables and lists); page feature test for both props and headings.

### Task 3: Enrichment writes inspectional notes (implementer)

- `BookDescriber::describe()` gains `list<string> $libraryTitles` ("Title by First Author", the book itself excluded). `BookDescription` gains `?InspectionalNotes`.
- `EnrichBook`: describe when summary, categories, or inspectional notes is missing; fill inspectional notes only if still empty on the fresh copy.
- `ClaudeDescriber`: schema gains `inspectional` (object or null): `oneThing`, `problem`, `keyIdeas` (list of `{lead, text}`), `keepInMind` (string or null), `tryThis` (string or null), `pairsWith` (list of `{title, author, note}`). Validate in code: 3 to 6 key ideas, 2 to 4 pairs, field length limits, no URLs, no line breaks or `[[`/`]]` inside fields; any failure drops `inspectional` only. Compose Markdown: `### The one thing`, `### The problem`, `### Key ideas` (numbered, bold lead), optional `### Keep in mind`, optional `### Try this`, `### Pairs with` (`- **[[Title]]**, by Author: note`, library titles first). Prompt: the template and voice from the design (plain, short sentences, no praise, no em dashes, no invented statistics, a short phrase at most when quoting; Keep in mind and Try this only when they add something, Try this general). maxTokens 4,000; Guzzle timeout 60 s.
- `bathys:enrich`: `inspectional notes` counts as a field (targets are books with fewer than five).
- Tests: describer (valid answer composes the expected Markdown, library-first ordering, each invalid case drops only inspectional, unknown book), `EnrichBook` (fills when empty, keeps existing, asks when only inspectional is missing), command output.

### Task 4: Docs and release (top-level session)

- Spec decision 35, the field table, version history; roadmap; CHANGELOG `[0.22.0]`; `package.json` 0.22.0.
- Reviews, merge, tag, confirm the live version.
- Move the two sample notes from `readingNotes` to `inspectionalNotes` (with `[[Title]]` references), then run `php artisan bathys:enrich` on production and spot-check the results.
