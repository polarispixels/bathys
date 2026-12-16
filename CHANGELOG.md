# Changelog

All notable changes to Bathys are documented here.

Format: [Keep a Changelog](https://keepachangelog.com/en/1.1.0/). Versioning: [SemVer](https://semver.org/), with the Bathys-specific rules in [`docs/development.md`](docs/development.md#versioning-and-releases). Document versions (such as the spec's) are tracked inside each document, not here.

## [Unreleased]

## [0.23.0] - 2026-12-16

### Added
- **Nightly backups.** `php artisan bathys:backup` saves a checked dump of the database and keeps the newest 30, plus any not yet collected. `deploy/collect-backups.sh` copies the dumps and the book covers to Ryan's PC. Forge raises an alert when a dump fails or nobody collects one for three days ([ADR-0017](docs/adr/0017-nightly-dumps-collected-by-ryans-pc.md)).
- A backup and restore guide.
- A getting-started guide: from a fresh clone to a running copy, then one small change and the test that catches it.
- ADR-0016: email alerts from an outside uptime check.

### Changed
- The README opens its status with a short block: version, live address, and the date it was last verified. A test fails the build when its version falls behind `package.json`.
- `.env.example` explains its settings and includes `ANTHROPIC_MODEL` and `SESSION_SECURE_COOKIE`.

### Fixed
- Docs that had fallen behind the code: the spec's version and data model, the deployment status and pipeline, the test suite table, and the roadmap's follow-ups.

## [0.22.0] - 2026-12-13

### Added
- **Inspectional notes on every book.** What a big fan of the book would tell you in a bookstore: the one thing, the problem, key ideas, an optional Keep in mind and Try this, and the books it pairs with. Enrichment writes them for every new book, and `php artisan bathys:enrich` fills them in for books that lack them (spec decision 35, [ADR-0015](docs/adr/0015-inspectional-notes-and-book-references.md)).
- **Book references in notes.** `[[Exact Title]]` in either kind of notes links to that book's page when it is in the library, and shows a "not in the library" tag when it is not. Links are worked out when the page is shown, so a book added later is linked everywhere at once.
- `update-book` takes `inspectionalNotes`.

### Changed
- The book page shows "Inspectional notes", then "Analytical notes" (the reading notes, still written only on request).
- Lists leave notes out: `search-books`, the API's book list, and the shelf page carry no notes. A single book (`get-book`, the API's book, the book page) includes them.

### Security
- Text Claude writes for inspectional notes can't carry links, images, or HTML: fields with brackets, angle brackets, backslashes, backticks, web addresses, or email addresses are refused.

## [0.21.1] - 2026-12-08

### Added

- The cover of The Roofing Technology Blueprint, Ryan's own book. Open Library has no edition of it, so the image Ryan supplied is kept in `public/covers` and attached by a data migration, like the first covers.

## [0.21.0] - 2026-12-08

### Added
- **`set-edition` MCP tool.** Claude chooses which edition a book is: it sets the ISBN and replaces the cover with that edition's cover from Open Library. It says whether the cover was replaced, and refuses an ISBN another book holds (spec decision 34).

### Changed
- A book's cover now follows its ISBN. A book with an ISBN gets that edition's cover or none, never a title-search cover; a book without one is still searched. Cover files are named by a fingerprint of the image, so a replaced cover shows at once, and the old file is deleted.

## [0.20.2] - 2026-12-08

### Fixed
- Most covers were silently dropped: Open Library now serves covers through a redirect to the Internet Archive, which enrichment refused. It now follows redirects to archive.org only, and logs why a cover is skipped.

## [0.20.1] - 2026-12-08

### Fixed
- Covers were never found: Open Library's search takes about 10 seconds from the server, and enrichment gave up at 10. Searches now get 30 seconds.

### Changed
- Deployment doc: after adding or changing a Forge environment value, the settings cache must be rebuilt (`php artisan config:cache`) or the site keeps the old values.

## [0.20.0] - 2026-12-07

Reading notes, and where to get a book.

### Added
- **Reading notes.** A book can carry a long-form study guide in Markdown, shaped by Adler's How to Read a Book, shown below the book on its page. Claude writes them through the MCP server's `update-book` tool; they are never written by enrichment (spec decision 32).
- **Where to get it.** Every book's page links to Amazon, Barnes & Noble, Bookshop.org, Half Price Books, WorldCat, Libby and OverDrive, Kindle, Libro.fm, and Audible. The links are searches built from the ISBN or the title and author, so nothing is stored (spec decision 33).

### Security
- Reading notes are rendered on the server with raw HTML stripped and unsafe links dropped.

## [0.19.0] - 2026-12-07

Every new book fills itself in.

### Added
- **Enrichment.** When a book is added (from Claude, OpenClaw, or the API), Bathys fills its empty fields right after replying: a cover and ISBN from Open Library, and a short summary and up to two of Ryan's categories from Claude. It never overwrites anything already set, never creates categories, and leaves a field empty when it is not sure (spec decision 31, [ADR-0014](docs/adr/0014-enrichment-through-ports-after-the-response.md)).
- `php artisan bathys:enrich` fills books added before enrichment existed.
- The test suite now fails on any real HTTP request.

### Security
- New secret `ANTHROPIC_API_KEY`, kept only in Forge's environment. Covers are downloaded once and served by Bathys; only real JPEGs under 2 MB are kept.

## [0.18.0] - 2026-12-07

See the wishlist.

### Added
- **A Shelf and Wishlist switch** at the top of the home page, each with its count. The wishlist is public to read, like the shelf (Ryan's choice, December 7, 2026). `/?status=wanted` opens it directly, and the category filter works on either list.
- A wanted book's page links back to the wishlist.

### Changed
- The category filter shows only the categories the current list uses.

## [0.17.0] - 2026-12-06

Manage the catalog from Claude and OpenClaw.

### Added
- **An MCP server at `/mcp`.** The Claude app, Claude Code, and OpenClaw can search the catalog, see a book, list categories, add a book, and edit one (details, summary, status, depth, categories). They cannot remove or hide a book or change the categories themselves. How to connect each client: [docs/mcp.md](docs/mcp.md).
- **OAuth sign-in for AI clients** through Laravel Passport: a client opens Bathys, Ryan signs in with his passkey and presses Approve ([ADR-0013](docs/adr/0013-mcp-sign-in-with-oauth-through-passport.md)).
- Summaries can be changed (through MCP for now).
- **Limits on AI clients:** a client may send Ryan back only to Claude's own addresses or to his own computer (`config/mcp.php`); access tokens last an hour and renew themselves, and a client unused for 30 days needs the passkey again; a token must carry the `mcp:use` scope; five client registrations an hour from one address.

### Changed
- **A repeat add is caught by title too** (spec decision 30): the same title with an author in common, or no authors on one side, is the same book. As with ISBNs, a wanted book added for the shelf moves to the shelf; any other repeat is refused, naming the book (contract 0.5.1).
- The deploy script creates the OAuth signing keys on the server the first time.

## [0.16.1] - 2026-12-06

Catalog changes from Ryan: two books out, the first wishlist in.

### Added
- **The first wishlist: 18 wanted books** (Atomic Habits, Deep Work, Meditations, and more). Ryan sent 20; two were already on the shelf. They have no page listing them yet: the wishlist page is still to come.

### Removed
- *Psychedelic Chemistry* and the Skinner family genealogy, with the cover image of the first (spec decision 29). The shelf now holds 47 books.
- The **Science** category, which held only *Psychedelic Chemistry*.

## [0.16.0] - 2026-12-06

Say how deeply a book has been read.

### Added
- **Set a book's depth from its page.** Signed in, the page lists the six levels with what each means; one tap sets the level. A visitor sees the current level only.
- **The shelf shows a book's depth** on its row once it is above "not yet read."
- `PUT /books/{id}/depth`, behind sign-in, calling the same `SetDepth` use case the API uses.

## [0.15.0] - 2026-12-06

Sign-in. The shelf stays public to read; changing anything needs Ryan's passkey.

### Added
- **Passkey sign-in, and nothing else.** A "Sign in" link in the footer of the shelf and the book pages; the signed-in name and "Sign out" when signed in.
- **`php artisan bathys:sign-in-link`:** creates the one account the first time, and prints a one-time link (15 minutes, single use). It is also the recovery path when every passkey is lost. Steps are in [the deployment doc](docs/deployment.md#authentication).
- **Security headers on every response:** `X-Content-Type-Options`, `X-Frame-Options`, `Referrer-Policy`.
- **An API rate limit** of 120 requests a minute, answered with 429 and the code `rate_limited` (contract 0.5.0).
- A test that walks every route and fails if one outside a short public list can be reached without signing in.
- Using a one-time link, or deleting a passkey, signs out every other session, so a lost device stops working.

### Changed
- The shared `auth.user` prop holds only the id, name, and email, and is null for a guest.
- An HTTP error the API has no specific answer for (a 413 or a 403) is an error document with its own status and the code `request_refused`, not a 500.
- The local disk no longer serves files by signed address; nothing used it.

### Removed
- Passwords, password reset, registration, two-factor codes, email verification, the dashboard, and account deletion from the starter kit.

## [0.14.0] - 2026-12-06

Categories, a filter on the shelf, and a summary for each book.

### Added
- **A book can carry a summary:** two or three plain sentences on what it is about. A `Summary` value object in the core, a `books.summary` column, and a read-only `summary` attribute in the API contract (now 0.4.0).
- **The first 14 categories and 41 summaries,** drafted by Claude and approved by Ryan, loaded by a data migration. Eight books have no summary, because Claude could not verify what they hold. Each book's page says "Summary drafted by Claude."
- **A category filter on the shelf:** a row of chips with counts above the list. The choice is kept in the address, so the back button from a book returns to the same list. Each row shows its book's categories.
- A book's categories on its page link to the shelf filtered to that category.

## [0.13.0] - 2026-12-06

Covers.

### Added
- **Covers for 31 of the 49 books,** on each book's page and as a small thumbnail on every row of the shelf. The other 18 keep the placeholder.
- The images ship with the app in `public/covers/`. They are Open Library's cover for each work, fetched once on December 6, 2026 at one request a second with a contact in the User-Agent, checked by eye, and resized. A page never loads a cover from another site (spec decision 27).
- A data migration that attaches each cover to its book by title, leaving any book that already has a cover alone.
- A `BookCover` component shared by the shelf and the book page.

## [0.12.0] - 2026-12-06

Something to look at: a page for each book, and Ryan's real shelf.

### Added
- **A page for every book** at `/books/{id}`, linked from the shelf: the cover (a placeholder until covers arrive), title, authors, how deep it has been read and what that level means, categories, ISBN, shelf or wanted, and the date added. Public for now, like the shelf.
- **Ryan's shelf list:** 41 more books, 49 in all, loaded by a migration that only inserts and skips a title already there.
- `Contract::assertMatchesSchema`, so page props are checked against the contract too.
- The [design](docs/designs/2026-12-05-book-page-design.md) and [plan](docs/plans/2026-12-05-book-page.md).

### Changed
- Each row of the shelf is a link, with hover and keyboard focus styles.
- The roadmap order: this part of step 1f came before sign-in, at Ryan's request (spec decision 26). Passkey sign-in is built on a branch and parked.

### Fixed
- A cover address may no longer contain a backslash, which a browser and the server read differently (#40).

## [0.11.0] - 2026-12-05

The API endpoints (roadmap step 1e, part one). The site looks the same; the catalog can now be read and changed over HTTP by a signed-in session. No account exists in production yet, so nobody can reach them until sign-in ships.

### Added
- **The ten operations in `contracts/openapi.yaml`, under `/api`:** list, add, show, change, and remove books; list, add, rename, and remove categories; list the depth levels. Every route requires the session.
- **Contract tests.** `tests/Support/Contract.php` reads the contract and checks each response's status, content type, and body against it, using `opis/json-schema`.
- **One renderer for every API error,** in the contract's shape: 401, 404, 409, 422, and 500, with a pointer to the member at fault. Every bad value in a request is reported at once.
- **In the core:** `ShowBook`; `ChangeBook`, which checks every part of a change before saving anything, so a change that fails changes nothing; and `BookAdded`, the result of `AddBook`, which says whether a book was made or a wanted one moved to the shelf.
- **In the contract (0.3.0):** a 500 response and the `server_error` code on every operation, and a size limit on lists (50 authors, 100 categories).
- **Tests that pin the protections:** every `/api` route carries the session and sign-in middleware, a cross-site write is refused, and routine refusals are not logged as errors. The architecture rule against touching repositories now covers all of `App\Http`.
- The [design](docs/designs/2026-12-05-api-endpoints-design.md) and [plan](docs/plans/2026-12-05-api-endpoints.md) for this step.

### Changed
- `AddBook` returns `BookAdded` instead of a `Book`.
- Development dependencies: `opis/json-schema` added; `symfony/yaml` now required directly.

## [0.10.0] - 2026-12-05

Persistence for the catalog (roadmap step 1d): Postgres now keeps everything the core knows about a book and a category. The site looks the same.

### Added
- **Three columns on `books`:** `isbn` (unique when present), `cover_url`, and `depth` (0 for every existing book, and the database refuses a level outside 0 to 5). The migration only adds; no stored value changes.
- **`categories` and `book_category` tables.** A link is deleted with its book or its category, so a removed category can never stay attached.
- **`CategoryRecord`, `CategoryMapper`, and `EloquentCategoryRepository`,** bound in the composition root. The rule that keeps records inside the persistence adapter now covers both records, and was seen to fail against a planted use.
- **Shared repository tests for every field,** run against the in-memory double and Postgres, plus Postgres-only tests: the cascade, the unique ISBN, a save that fails halfway changes nothing, and listing the catalog in two queries.
- The [design](docs/designs/2026-12-05-persistence-design.md) and [plan](docs/plans/2026-12-05-persistence.md) for this step.

### Changed
- Every use case now works on the real database, including the repeat rule (a wanted book added again for the shelf moves there) and removing a category.

## [0.9.0] - 2026-12-05

The API contract for Phase 1 (roadmap step 1c), written before any endpoint exists.

### Added
- **`contracts/openapi.yaml` describes ten operations:** list, add, show, change, and remove a book; list, add, rename, and remove a category; and list the six depth levels. Each names the use case that does the work and the errors it can return ([design](docs/designs/2026-12-05-api-contract-design.md), [plan](docs/plans/2026-12-05-api-contract.md)).
- **The domain's limits in the contract:** a title 500 characters, an author name 200, a category name 100, a cover address 2,000, depth 0 to 5. A new architecture test fails if the contract and the domain disagree (closes #22).

### Changed
- **The book shape is complete:** ISBN, cover, depth, and categories join title, authors, status, and the added time. The shelf page's props carry the full shape now; the new members are empty until step 1d stores them.
- No separate OpenAPI linter was added; `docs/ai-tooling.md` records why.

## [0.8.0] - 2026-12-05

The application layer (roadmap step 1b): everything Ryan can do with the catalog now exists as a use case, tested without a database. The site looks the same; the screens and endpoints that call these come in later steps.

### Added
- **Book use cases:** `AddBook` (now with status, ISBN, and cover), `EditBook`, `RemoveBook`, `MoveBook`, and `SetDepth`.
- **Category use cases:** `AddCategory`, `RenameCategory`, `RemoveCategory`, `ListCategories`, `CategorizeBook`, and `UncategorizeBook`. A category name is used once, ignoring case and spacing. Removing a category takes it off its books and removes no book.
- **`ListBooks` with `BookFilter`:** the shelf or the wishlist in title order, narrowed by category, depth, author, or text found in a title or an author's name.
- **A `CategoryRepository` port,** `find`, `remove`, and `all` on `BookRepository`, and category ids from `IdGenerator`.
- **Spec decisions 23 and 24** (spec v0.8), with the [design](docs/designs/2026-12-05-application-layer-design.md) and [plan](docs/plans/2026-12-05-application-layer.md) for this step.

### Changed
- **Adding a book that is already in the catalog** (same ISBN): a wanted book added for the shelf moves to the shelf; any other repeat is refused and names the book already there (decision 23).
- **Printed-music numbers (979-0) are no longer accepted as ISBNs** (decision 24, #34).
- `ListBooks` replaces `ListShelf`; the shelf page calls it and shows the same books.
- The in-memory test doubles copy on save and on read, so a use case that forgets to save fails its test (#23).

## [0.7.0] - 2026-12-05

The domain core is complete (roadmap step 1a). Nothing on the site changes yet: these are the rules later steps save, serve, and show.

### Added
- **`Isbn`:** accepts ISBN-10 and ISBN-13 with hyphens, spaces, or the dashes a web page uses, checks the check digit, and keeps the 13-digit form, so both spellings of one book compare equal. A 13-digit barcode that is not a book is refused.
- **`CoverUrl`:** an `https` web address with a host. `http` is upgraded and the host is lowercased; other schemes, addresses with a username or password, characters outside plain ASCII, and addresses over 2,000 characters are refused.
- **`Depth`:** the six Adler levels, 0 to 5, each with the spec's name and one-line meaning.
- **`Category`,** with `CategoryId` and `CategoryName`. Names match ignoring case and spacing and keep the capitalization first typed.
- **`Book`** now carries an ISBN, a cover, categories, and a depth, and can be retitled, categorized, and moved between the shelf and the wishlist with everything else kept. Depth can be set to any level at any time.
- **Length limits** on typed text: a title 500 characters, an author name 200, a category name 100 (#22; the API contract mirrors them in step 1c).
- The [build plan](docs/plans/2026-12-05-domain-core.md) for this step.

### Fixed
- Text that is not valid UTF-8 is refused with its own message; it used to be reported as blank (#22).
- An error message about a rejected id no longer repeats input that is very long or not valid UTF-8, which could not be sent as JSON.

### Changed
- The top-level model in `CLAUDE.md` and `docs/ai-tooling.md` is now Claude Fable 5.2 (was 5.1), with its lower price ($8 / $40 per million tokens) and the cost comparisons that follow from it.

## [0.6.0] - 2026-12-05

The first visual style. Bathys now looks like a page made for reading instead of the starter kit's grays.

### Added
- **Contemporary Editorial Design with the Ink, Paper, and Signal palette,** chosen by Ryan from the [Polaris Pixels Visual Design Laboratory](https://polarispixels.com/laboratory) ([design](docs/designs/2026-12-05-visual-style-design.md)). Ink `#111827` for text and rules, Paper `#FFFFFF` for the page, Signal Blue `#0057B8` for anything you can act on. Two tints are mixed from Ink and Paper: a light wash for hover and selected states, and a softer ink for supporting text and placeholders. Newsreader for headings and reading text, Instrument Sans for labels. Square corners.
- **ADR-0012: one theme file of named colors and fonts.** Every color and typeface is defined once in `resources/css/app.css` under a role name, so a palette change edits one file. A new architecture test fails if a hex color appears in a page or component; it was seen to fail on the progress bar color, now the primary role.

### Changed
- **The shelf page** in the editorial style: a large serif masthead, serif titles, authors in small sans, hairline rules between books.
- **Light only for now.** The app no longer follows the phone's dark mode until a dark palette is chosen and checked. The starter kit's Appearance settings page is removed, and toasts and the two-factor QR code no longer switch to dark. The docs site keeps its own look for now (#27).
- **Corners are square at every size,** including the sign-in card.

### Removed
- The Appearance settings page (`/settings/appearance`), the `appearance` cookie, and its middleware.

## [0.5.0] - 2026-11-07

The first useful page: `/` lists the books on the shelf, seeded with eight books, built as a thin slice through every layer the architecture describes. Ryan's call: a minimum viable product that later steps widen.

### Added
- **The shelf home page.** `/` shows the books on the shelf in title order, each with its authors, served by `ShelfController` through the `ListShelf` use case and `BookResource`, the same JSON:API shape the contract describes ([ADR-0008](docs/adr/0008-web-ui-shares-the-api-contract.md)). It replaces the coming-soon page and is public until sign-in exists (spec v0.6, Decisions Log 20).
- **The first domain classes** in `core/`: `Book` with its `Title`, `Author`, `BookId`, and `Status`, plain PHP with framework-free tests, written as the domain core design specifies (Unicode whitespace, NFC normalization, UTC `addedAt`, control and bidirectional characters rejected).
- **Ports and use cases:** `BookRepository`, `Clock`, and `IdGenerator`; `AddBook` and `ListShelf`; in-memory doubles in `tests/Doubles/` and a shared repository suite (`tests/Shared/`) that runs against both the in-memory double and Eloquent.
- **Persistence on Postgres:** the `books` table, `BookRecord`, `BookMapper`, `EloquentBookRepository`, the system clock and UUID v7 adapters, and the `CoreServiceProvider` composition root. Two architecture rules keep `BookRecord` inside the persistence adapter and keep controllers on use cases; both were planted with a violation and seen to fail. The framework test suites now run on Postgres (`bathys_test` locally, the CI service in CI).
- **Seeding that needs nobody:** an idempotent `ShelfSeeder` adds the eight books through `AddBook` for `db:seed`, and a data migration inserts the same rows on deploy, so production seeds itself. The starter kit's test user is no longer created by `db:seed`.
- **Contract types:** `resources/js/types/api.d.ts` is generated from `contracts/openapi.yaml` (`npm run contract:types`) and `composer ci:check` fails if the committed file is stale.
- The home page is rate limited (60 requests a minute per address).

### Fixed
- `llms.txt` summaries fall back to a document's first labeled line when it has no plain paragraph, so plan documents no longer get an empty description.

### Changed
- `README.md` describes what is live; `docs/development.md` records the Postgres test setup and the `Adapters` suite; CLAUDE.md gains the `contract:types` command and the seeding trap.

## [0.4.0] - 2026-11-07

The documentation site, and the repository made public. Read it at https://bathys.polarispixels.com/docs.

### Added
- **The documentation site at `/docs`** ([ADR-0011](docs/adr/0011-docs-site-rendered-from-the-repository.md)): every repository document (`docs/**`, the README, the changelog, `core/README.md`) rendered as a public page with a sidebar, each also served as raw markdown at `/docs/<slug>.md`, and `/llms.txt` as a plain-text map for language models. Relative links between documents are rewritten to site pages, or to GitHub for files outside the set. Styled with `@tailwindcss/typography`.
- **A self-updating "Where things stand" block** on the docs front page: the live version and release date, the latest changelog paragraph, and the roadmap's status tables, read from the repository on every request. The front page's orientation text is `docs/index.md`.
- Docs routes run without sessions or CSRF, are rate limited, and send a public five-minute cache header. Slugs are only ever keys into a catalog built by scanning the repository; symlinked files under `docs/` are never served.
- Design for the domain core, Phase 1 step 1a (`docs/designs/2026-11-07-domain-core-design.md`): the book, its value objects, status, depth, and categories as plain PHP, with a Claude Desktop review applied (NFC normalization and Unicode whitespace for every text value, `https`-only cover URLs, `addedAt` in UTC, `Depth::tryFrom()` at the edges). Spec v0.5 records the three decisions it raised (Decisions Log 17 to 19).
- `composer.json` declares `ext-intl`, `ext-mbstring`, and `league/commonmark`.

### Changed
- **The GitHub repository is public** (Ryan's decision, November 7, 2026), so the docs site can link to it. The history was scanned for secrets first; none were found.
- The deployment doc no longer claims the Forge API token cannot run commands (a token that can manage deploys can replace the deploy script), and no longer names the token file's path or expiry. The environment inventory gains `APP_URL` and `DOCS_REPOSITORY_URL`.
- The release checklist in CLAUDE.md and the pipeline diagram in the deployment doc name the real script, `npm run types:check` (there is no `typecheck` script).
- Roadmap: the docs site was built first, before the domain core, as a quick win; step 1a is designed and next.

## [0.3.0] - 2026-11-07

The re-scope to a book catalog, the production pipeline, and the tooling for the build. Live at https://bathys.polarispixels.com.

### Added
- The Bathys icon: a deep-blue tile with an open book over three depth bars. `scripts/generate-icons.py` draws it from one set of shapes into `public/icon.svg`, `favicon.svg`, `favicon.ico` (16, 32, 48 px), and `apple-touch-icon.png`, replacing the starter kit's icons.
- The coming-soon page shows the icon, and the current version at the bottom. The version reaches every Inertia page as the shared `appVersion` prop, tested against `package.json`.

### Changed
- **Re-scoped from a reading tool to a personal book catalog** (spec v0.4): the shelf, the wishlist, editable categories, and one rating per book, the Adler depth level (0 to 5) set directly. Version 1 adds books by hand, by title search, and by ISBN barcode scan. Passes, sessions, checklists, focus aids, captures, sections, the next-up picker, extra facets, relationships, syntopical work, review summaries, discovery, purchase links, and shelf-photo import moved to the spec's Later section.
- Roadmap Phase 1 re-planned for the catalog; Phase 3 folded into Later; GitHub milestones renamed (Phase 1: Catalog, Phase 2: MCP, Later), and the queue-worker issue (#9) moved to Later.
- README, CLAUDE.md, `core/README.md`, the `security-reviewer` agent, the deployment doc, the coming-soon page, and the GitHub repository description now describe the catalog.
- Doc drift fixed: README status (v0.2.0 is live, with CI deploys since) and PHP 8.4 in its stack; the roadmap's Phase 0 lists ADR-0010, the live production setup, and the CI deploy job, and its step 0 entry no longer says CI is waiting for a GitHub repository.
- `docs/ai-tooling.md` updated for the catalog scope (no session screen, dim mode, or vision adapter in version 1) and checked against the current subagent documentation (`/agents` no longer lists subagents; `claude plugin validate .claude/agents` checks them). `docs/development.md` aligns its CLAUDE.md budget with CLAUDE.md (12,000 characters for our part, 30,000 in total) and names the plugin-review tools.

### Added
- Production: https://bathys.polarispixels.com on Forge (polished-monaco), zero-downtime deployments, Let's Encrypt for the domain and `www`, a read-only GitHub deploy key for Forge.
- The Forge deploy script in the repository (`deploy/forge-deploy.sh`), including the step that shares `storage/` across releases.
- AI tooling (`docs/ai-tooling.md`, drafted in Claude Desktop, reviewed and corrected here): model and effort routing, four committed subagents in `.claude/agents/` (`implementer`, `reviewer`, `security-reviewer`, `scout`), superpowers and php-lsp enabled at project scope, a staged plan for adding tools by roadmap step, and what is deliberately not used.
- Issue tracking: milestones for Phases 1 to 3, Bug and Idea issue forms, a triage routine (`docs/development.md`), and the known Phase 1 follow-ups filed as issues #6 to #11.
- A CI `deploy` job: after the checks pass on `main`, it calls the Forge deploy hook and waits until the live version matches `package.json`. The secret is set, and the job was verified end to end.

### Changed
- Postgres 18 locally and in CI, matching production (polished-monaco runs 18, not 17).

## [0.2.0] - 2026-11-07

A public "coming soon" page, and the app made safe to put on the internet.

### Added
- Coming-soon page at `/`: the name, its meaning, and one sentence on what Bathys does. Replaces the starter kit's welcome page.
- Tests proving registration is unavailable (`GET` and `POST /register` return 404).
- Local Postgres 17 in Docker (`compose.yaml`, port 5433), with a separate `bathys_test` database.
- ADR-0010: host at `bathys.polarispixels.com` on the main Forge server, set up like Bubbles and Bows.
- Issue label convention (MoSCoW, effort, type), matching Ryan's other projects.

### Removed
- Public registration (Fortify's registration feature, the register page, and the login page's "Sign up" link). Bathys has one user, created on the server.

### Changed
- CI runs Node 22, the version on both Forge servers.
- The spec's last open question (domain name) is answered.

## [0.1.0] - 2026-11-07

Foundations: the documents, the scaffold, and the guards that keep the architecture honest. No reading features yet.

### Added
- Product spec (`docs/spec.md`, v0.3), renamed from "Reading Tracker" to Bathys, with a decisions log.
- Architecture Decision Records ADR-0001 to ADR-0009 and an index (`docs/adr/`).
- Development method (`docs/development.md`), deployment and secrets (`docs/deployment.md`), roadmap (`docs/roadmap.md`), and agent orientation (`CLAUDE.md`), drawing on lessons from block-buddies, indigo-nebula, and knight-notes.
- Laravel 13 React starter kit (Inertia, TypeScript, Fortify with passkeys, Wayfinder, Pest, Larastan, Pint).
- Laravel Boost for AI-assisted development, configured for Claude Code only.
- The domain core namespace `Bathys\` in `core/`, with architecture tests that fail the build if the core imports the framework or the app layer.
- A release-consistency test: the build fails if `package.json`'s version has no dated changelog entry.
- The app version in `<meta name="app-version">`, for verifying deploys.
- CI on GitHub Actions with a Postgres service.
- Repository guards: `.gitignore` (which versions agent configuration, unlike the starter kit's) and a committed `.claude/settings.json` that denies agent reads of `.env` files.

### Changed
- PHP pinned to 8.4 everywhere: `composer.json` requires `^8.4` with platform `8.4.1` (the floor Laravel 13's Symfony 8 components need), and CI runs 8.4. CI Node is 24, matching local.
