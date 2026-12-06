# First Categories, a Shelf Filter, and Summaries Implementation Plan

> **For agentic workers:** REQUIRED SUB-SKILL: Use superpowers:subagent-driven-development (recommended) or superpowers:executing-plans to implement this plan task-by-task. Steps use checkbox (`- [ ]`) syntax for tracking.

**Goal:** Every book can carry a summary, the approved 14 categories and 41 summaries are loaded, and the shelf filters by category.

**Architecture:** A `Summary` value object on `Book` in the core, carried by the persistence adapter and serialized by `BookResource` under the contract. A data migration loads the approved table. The shelf filters in the browser from props it already has plus the category list.

**Tech Stack:** Laravel 13, PHP 8.4, Pest, Postgres 18, Inertia v3, React, Tailwind.

**Spec:** [`docs/designs/2026-12-06-categories-and-summaries-design.md`](../designs/2026-12-06-categories-and-summaries-design.md)

## Global Constraints

- `core/` imports nothing from the framework. Never weaken an architecture test.
- Contract first: `contracts/openapi.yaml`, then `npm run contract:types`, committed together before `composer ci:check`.
- Migrations only add. No existing value changes. `down()` of the data migration does nothing.
- Props go through the JSON:API resources (ADR-0008).
- No network calls. No new dependencies. No em dashes.
- Before each commit: `vendor/bin/pint --dirty --format agent`, `npx vp check --fix resources/js`, then `composer ci:check` on its own (never piped).

## Review Focus

1. A book already in a category, or with a summary, before the data migration runs keeps both. Pinned in Task 2.
2. A category name that already exists in another capitalization is reused, not duplicated. Pinned in Task 2.
3. A summary with markup in it is shown as text. Pinned in Task 1 (resource returns it unchanged) and by React's escaping.
4. `?category=` holding an unknown or malformed id shows the whole shelf, not an empty page or an error. The server side is pinned in `ShelfPageTest`; the browser's fallback was checked by hand, since there is no frontend test runner.
5. A stored summary longer than the limit cannot be written through the domain. Pinned in Task 1.

---

### Task 1: A book carries a summary

**Files:**
- Create: `core/Domain/Book/Summary.php`, `core/Domain/Book/InvalidSummary.php`, `tests/Core/Domain/Book/SummaryTest.php`, `database/migrations/2026_12_06_000010_add_summary_to_books.php`
- Modify: `core/Domain/Book/Book.php`, `contracts/openapi.yaml`, `resources/js/types/api.d.ts` (generated), `app/Models/BookRecord.php`, `app/Adapters/Persistence/BookMapper.php`, `app/Http/Resources/BookResource.php`, `tests/Shared/BookRepositoryContract.php`, the in-memory repository double if it copies fields, existing tests that list a book's attributes

**Interfaces (produces):**
- `Summary::fromString(string $text): self` (trims; throws `InvalidSummary` when empty, longer than `Summary::MAX_LENGTH = 2000` characters, or holding a control character other than `\n`), `toString(): string`, `equals(self): bool`. Mirror `Title` and `InvalidTitle`.
- `Book::__construct(..., ?Summary $summary = null)` as the last parameter; `Book::summarize(?Summary $summary): void`; `Book::summary(): ?Summary`.
- Contract: `summary` in the Book attributes schema, `type: [string, 'null']`, `maxLength: 2000`, in `required`; not added to any request body. `info.version` 0.4.0.
- `books.summary` text nullable.

- [x] Tests: `SummaryTest` (trims, refuses empty, refuses 2001 characters, accepts 2000, refuses a control character, keeps a line break, keeps `<b>` unchanged); a `Book` test for `summarize` and clearing; `test_a_summary_survives_a_save` and `test_clearing_a_summary_survives_a_save` in `BookRepositoryContract`; the resource and contract tests show `summary` (null and set).
- [x] Run the Core and Adapters suites. Expected: FAIL.
- [x] Contract, generated types, domain, migration, record, mapper, resource.
- [x] `composer ci:check`. Expected: PASS.
- [x] Commit `feat(catalog): a book carries a summary`.

### Task 2: Load the approved categories and summaries

**Files:**
- Create: `database/migrations/2026_12_06_000020_load_the_first_categories_and_summaries.php`, `tests/Feature/CategoriesAndSummariesMigrationTest.php`
- Modify: tests the new data makes untrue (change only what is now false)

**Interfaces (consumes):** Task 1's `books.summary`; tables `categories`, `book_category`.

The data is the approved table (49 entries: title, one or two category names, a summary or null), copied exactly into a private constant with single-quoted strings.

- [x] Tests: after migrations there are 14 categories with the names in the design, 56 links, 41 books with a summary and 8 without; every book is in one or two categories; every book loads through `ListBooks`, so every summary passes `Summary`; `The $100 Startup` is in `Entrepreneurship`; `up()` again changes nothing; a category named `technology` created first is reused (still 14, one named `technology`); a book given its own summary and an extra category first keeps both; no column of `books` other than `summary` and `updated_at` changes.
- [x] Run. Expected: FAIL.
- [x] Implement: category ids are UUID v7; names matched with `lower(trim(name)) = lower(?)`; titles with `lower(trim(title)) = lower(?)`; links inserted with `insertOrIgnore`; summaries set only `whereNull('summary')`.
- [x] `composer ci:check`. Expected: PASS.
- [x] Commit `feat(data): the first categories and summaries`.

### Task 3: The shelf filter and the summary on the page

**Files:**
- Modify: `app/Http/Controllers/Web/ShelfController.php`, `resources/js/pages/shelf.tsx`, `resources/js/pages/book.tsx`, `tests/Feature/ShelfPageTest.php`, `tests/Feature/BookPageTest.php`
- Create (if it keeps `shelf.tsx` readable): `resources/js/components/category-chips.tsx`

**Interfaces:** `ShelfController` adds prop `categories` (`ListCategories` through `CategoryResource`, same shape the book page uses), checked against the contract in the test.

- [x] Tests: the shelf page has a `categories` prop matching the contract schema with 14 entries; the book page's `book` prop carries `summary`.
- [x] Shelf: chips ("All" first, then categories by name, each with its count) as buttons with `aria-pressed`, wrapping on a phone; the list shows books in the chosen category; a line says how many are shown; an empty result says so; each row lists its category names in small type. The choice lives in `?category=<id>` (read on load, written with `history.replaceState` or Inertia's equivalent without a server visit); an unknown id means all.
- [x] Book page: the summary as a paragraph with "Summary drafted by Claude." in small muted type under it; nothing when there is none. Each category name links to `/?category=<id>`.
- [x] `npm run build`; open both pages on a local server and confirm the data is there.
- [x] `composer ci:check`. Expected: PASS.
- [x] Commit `feat(web): filter the shelf by category, and a summary on each book's page`.

### Task 4: Review and release (top-level session)

- [x] Look at both pages in a browser (desktop width; phone width is still to be checked on a phone).
- [x] `reviewer` on the branch, with the migration proved on the test database; fixes landed.
- [x] Spec (a book has a summary; decisions log), roadmap, CHANGELOG `[0.14.0]`, README, version.
- [ ] Release checklist; confirm the live version, 14 categories, and a summary on a live book page.
