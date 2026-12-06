# Design: a page for each book

**Status:** Built in v0.12.0 (December 6, 2026) by [its plan](../plans/2026-12-05-book-page.md), and frozen.
**Roadmap item:** [Phase 1, step 1f](../roadmap.md#phase-1-catalog), pulled forward
**Builds on:** [the shelf slice design](2026-11-07-shelf-slice-design.md), [ADR-0008](../adr/0008-web-ui-shares-the-api-contract.md) (page props share the API's shapes)

---

## Intent

Ryan looked at the live site on December 5, 2026 and expected to click a book and see it. The shelf was a list that led nowhere. This step gives every book its own page and links the shelf to it.

It jumps the roadmap's order on purpose. Sign-in (step 1e, part two) is built on a branch and parked: Ryan asked for something to look at first. A page that only reads needs no sign-in.

## Goals

1. Each book on the shelf links to a page for that book.
2. The page shows what Bathys knows: cover, title, authors, depth (the level's name and what it means), categories by name, ISBN, shelf or wanted, and the date it was added.
3. The page gets its data in the same shapes the API uses, so the contract covers it.

## Non-goals

- Editing, adding, or removing (they need sign-in).
- Looking anything up from Open Library (step 1g). A book with no cover shows a plain placeholder.
- A wishlist page.

## Decisions (December 5, 2026)

| # | Decision |
|---|---|
| 1 | **The address is `/books/{id}`,** the same id the API uses. A slug made from the title would read better but changes when a title is corrected. |
| 2 | **The page is public for now,** like the shelf (spec decision 20). It goes private with the shelf when sign-in ships. A wanted book's page can be opened by anyone who has its address, but nothing public links to it. |
| 3 | **Three props, each through its resource:** `book` (a `BookDocument`), `categories` (the book's categories only, as `CategoryResource`s, so the page can show names), and `depthLevel` (the one `DepthLevelResource` for the book's depth). The controller calls `ShowBook` and `ListCategories`. |
| 4 | **An unknown or malformed id is the app's ordinary 404 page.** |
| 5 | **A cover is shown only as an image element** with `referrerPolicy="no-referrer"`, lazy loading, and the title as its alternative text. A cover address is never put into CSS. |
| 6 | **Cover addresses may not contain a backslash.** The security review of the endpoints found that `https://169.254.169.254\.example.com/x` was accepted, and that a browser and PHP read its host differently. Now that covers are about to be shown, `CoverUrl` refuses a backslash ([#40](https://github.com/polarispixels/bathys/issues/40)). |
| 7 | **The shelf row is one link** around the title, with the authors beside it, big enough to tap on a phone. |

## Loading Ryan's list

The same release loads the list of books Ryan sent on December 5, 2026, with a data migration that only inserts (`2026_12_05_000010_load_the_shelf_list.php`): 47 titles, of which six were already among the first eight, so 41 are added. His choices: one entry per title (four editions of one book are one entry; extra copies are not recorded), shelf numbers dropped, the first eight kept. A title already present, in any capitalization, is skipped.

## What looking at it changed

The tests passed with two faults only a browser showed: the page was wrapped in the starter kit's sidebar layout, and the date added was printed in UTC, a day ahead for an evening in Ohio. The page now uses the shelf's bare layout and the reader's own time zone.

## Tests

- Feature: the page renders for a shelf book with the three props in the contract's shapes (checked with the contract helper against `BookDocument`); categories come back by name; a wanted book renders; an unknown id and a malformed id are 404; the shelf page's first book links to its page (the prop carries the id, and the page builds the link from the named route).
- Core: `CoverUrl` refuses a backslash.
- The contract helper gains a way to check any value against a named schema, since page props are not HTTP responses.

## Out of scope

- Depth as something you can change from the page.
- Cover lookup, search, and filters on the shelf.
