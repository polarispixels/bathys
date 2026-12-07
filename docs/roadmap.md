# Roadmap

The single place for what's next and what's deliberately deferred. Read this before proposing "new" work: it may already be planned or deliberately deferred.

**Maintenance:** update the status board in the same commit that ships an item (`done vX.Y.Z` plus one line on what was actually built). Reordering the sequence is a deliberate, discussed change.

Phase scope comes from [the spec's phasing](spec.md#suggested-phasing). Steps come from the Phase 1 plan, which becomes `docs/plans/` documents as each stage is designed. Each phase has a matching [GitHub milestone](https://github.com/polarispixels/bathys/milestones); bugs, ideas, and chores are issues in those milestones (see [development](development.md#issues-and-labels)).

---

## Phase 0: Foundations

| Item | Status |
|---|---|
| Product spec (now v0.5), ADR-0001 to ADR-0010, README | done (docs only) |
| Development method, deployment and secrets, CLAUDE.md, roadmap, changelog | done (docs only) |
| Production at https://bathys.polarispixels.com (Forge, zero-downtime, Let's Encrypt) and the CI deploy job | done: live since v0.2.0; the CI deploy job and the Forge setup shipped in v0.3.0 |
| Issue tracking (milestones, issue forms, triage) and AI tooling (`docs/ai-tooling.md`, four subagents, project plugins) | done v0.3.0 |

## Phase 1: Catalog

| Step | Item | Status |
|---|---|---|
| 0 | Scaffold Laravel 13 (React starter kit, Pest, Postgres, Boost, Pint, Larastan); `core/` autoload; architecture tests; version/changelog sync test; CI workflow without deploy | done v0.1.0: scaffold committed untouched, then PHP 8.4 pinned, Boost (Claude Code only), `core/` with dependency rules proven against a planted violation, release-consistency test, version meta tag, CI with Postgres (Postgres 18 since, matching production). CI has run on every push since the GitHub repository was created November 7, 2026. Local Postgres runs in Docker (`compose.yaml`). |
| docs | Documentation site at `/docs`, rendered from the repository's markdown with a self-updating front page ([design](designs/2026-11-07-docs-site-design.md), [ADR-0011](adr/0011-docs-site-rendered-from-the-repository.md)) | done v0.4.0: live at https://bathys.polarispixels.com/docs, with `/llms.txt`; built first, before the domain core |
| slice | **The shelf home screen, a thin slice through every layer** ([design](designs/2026-11-07-shelf-slice-design.md)): `/` lists the shelf, seeded with eight books, built through domain, ports and use cases, contract, Postgres persistence, seeder, and an Inertia page. Delivers early: from 1a `Book`, `BookId`, `Title`, `Author`, `Status`; from 1b the `BookRepository`, `Clock`, and `IdGenerator` ports, the in-memory doubles, the shared repository suite, `AddBook`, and `ListShelf`; from 1c the `books` resource schemas in `contracts/openapi.yaml` and generated TypeScript types; from 1d the `books` migration, `BookRecord`, the mapper, the Eloquent repository, and the composition root; from 1f a plain browse-the-shelf screen. Ryan's reorder, November 7, 2026: prove the architecture end to end once, then widen each layer. | done v0.5.0: live, eight books on the shelf; trimmed to an MVP (the contract validator, the development seeder, and a separate mapper test were cut; the seed runs from a data migration on deploy) |
| style | **The first visual style** ([design](designs/2026-12-05-visual-style-design.md), [ADR-0012](adr/0012-one-theme-file-of-named-colors-and-fonts.md)): Contemporary Editorial Design with the Ink, Paper, and Signal palette, chosen from the Polaris Pixels Visual Design Laboratory; Bento as a secondary layout for index screens later | done v0.6.0: theme colors and fonts in one file, Newsreader for reading text, light only, the shelf page restyled, and a test that keeps raw colors out of pages |
| 1a | Domain core: `Book`, `BookId`, `Title`, `Author`, `Isbn` (validated ISBN-10 and ISBN-13), `CoverUrl`, `Status` (shelf or wanted), `Category`, `Depth` (0 to 5) | done v0.7.0 ([design](designs/2026-11-07-domain-core-design.md), [plan](plans/2026-12-05-domain-core.md)): `Isbn`, `CoverUrl`, `Depth`, and `Category` with its id and name; `Book` gained its ISBN, cover, categories, depth, retitling, and moves between the shelf and the wishlist; titles and names got length limits. Domain only: nothing new is saved or shown until 1b to 1f |
| 1b | Application layer: ports, in-memory doubles, shared repository suite; use cases to add, edit, and remove a book, move it between the wishlist and the shelf, categorize it, set its depth, manage categories, and list and filter the shelf and the wishlist | done v0.8.0 ([design](designs/2026-12-05-application-layer-design.md), [plan](plans/2026-12-05-application-layer.md)): twelve use cases, a category port, and in-memory doubles that copy like a real database. A book added again for the shelf while it is on the wishlist moves to the shelf; any other repeat by ISBN is refused (spec decision 23). Lists are filtered and sorted in the use case. Core only: the new fields reach Postgres in 1d, and the shelf page is unchanged |
| 1c | OpenAPI contract for Phase 1 resources (no review checkpoint: Ryan's call, December 5, 2026, [spec decision 22](spec.md#decisions-log)) | done v0.9.0 ([design](designs/2026-12-05-api-contract-design.md), [plan](plans/2026-12-05-api-contract.md)): ten operations on books, categories, and depth levels in `contracts/openapi.yaml`, with the domain's limits mirrored and a test that keeps them equal. The shelf page's book props now carry the full shape (ISBN, cover, depth, categories). No endpoints yet; they arrive in 1e |
| 1d | Persistence: migrations, `*Record` models, mappers, Eloquent repositories, composition root | done v0.10.0 ([design](designs/2026-12-05-persistence-design.md), [plan](plans/2026-12-05-persistence.md)): `books` gained ISBN, cover, and depth; new `categories` and `book_category` tables; `CategoryRecord` with its mapper and repository. The shared repository suites now prove every field against both the in-memory double and Postgres, and every use case works on the real database |
| 1e | JSON:API endpoints, contract tests, passkey sign-in for the one user | part one done v0.11.0 ([design](designs/2026-12-05-api-endpoints-design.md), [plan](plans/2026-12-05-api-endpoints.md)): the ten operations exist under `/api` behind the session, each response checked against the contract by a test; the core gained `ShowBook`, `ChangeBook`, and an `AddBook` result. Part two done v0.15.0 ([design](designs/2026-12-05-passkey-sign-in-design.md), [plan](plans/2026-12-05-passkey-sign-in.md)): passkey-only sign-in, the account and recovery command, security headers, an API rate limit; the shelf stays public to read ([spec decision 20](spec.md#decisions-log)). Ryan's first sign-in is #7 |
| 1f | Web UI: generated TypeScript types; mobile-first add-a-book and browse screens for the shelf and the wishlist; category management | started early, v0.12.0 ([design](designs/2026-12-05-book-page-design.md), [plan](plans/2026-12-05-book-page.md)): every book on the shelf links to its own public page, and Ryan's shelf list is loaded (49 books). Pulled ahead of sign-in at Ryan's request ([spec decision 26](spec.md#decisions-log)). Covers for 31 books in v0.13.0, kept in the repository ([spec decision 27](spec.md#decisions-log)). The first 14 categories, a category filter on the shelf, and a summary for each book in v0.14.0 ([design](designs/2026-12-06-categories-and-summaries-design.md), [plan](plans/2026-12-06-categories-and-summaries.md)). Setting a book's depth from its page in v0.16.0 ([design](designs/2026-12-06-set-depth-design.md), [plan](plans/2026-12-06-set-depth.md)). Two books removed and the first 18 wanted books loaded in v0.16.1 ([spec decision 29](spec.md#decisions-log)). The wishlist, as a switch on the home page, in v0.18.0. Enrichment of every new book (cover, ISBN, summary, categories) in v0.19.0 ([design](designs/2026-12-07-enrichment-design.md), [plan](plans/2026-12-07-enrichment.md)). Still planned: add, edit, and category screens |
| 1g | Faster ways in: Open Library title search and ISBN lookup (a `MetadataLookup` port), barcode scan in the browser | planned |
| | **1.0.0:** Phase 1 complete and in daily use | |

**Open follow-ups** for this phase are GitHub issues in the [Phase 1 milestone](https://github.com/polarispixels/bathys/milestone/1): backups (#6), the user account and passkey (#7), passkey recovery (#8), the step 1e follow-ups from the contract review (#37), the version in the footer (#10), Forge token renewal (#11), the quarterly AI tooling review (#13), bringing the docs site into the editorial style (#27), and visible keyboard focus in menus (#28).

## Phase 2: MCP

An MCP server inside the app ([ADR-0009](adr/0009-mcp-server-inside-laravel.md)), so Claude can add and update books by conversation.

**Started early, v0.17.0** ([design](designs/2026-12-06-mcp-server-design.md), [plan](plans/2026-12-06-mcp-server.md), [ADR-0013](adr/0013-mcp-sign-in-with-oauth-through-passport.md)): pulled ahead of the rest of step 1f at Ryan's request. Claude (app and Code) and OpenClaw sign in with OAuth and can search, add, and edit books; no removing, hiding, or category management. Connecting: [mcp.md](mcp.md). Repeat adds are caught by title as well as ISBN ([spec decision 30](spec.md#decisions-log)).

## Later (not scheduled)

Everything deferred by the November 7, 2026 re-scope, and older "later" ideas, is listed in [the spec's Later section](spec.md#later): the reading-tool features (passes, sessions, checklists, focus aids, captures, the next-up picker), facets beyond category, relationships and syntopical work, review summaries, discovery, purchase links, shelf-photo import, Kindle highlights, integrations, a public page, and a native app. Their GitHub issues live in the [Later milestone](https://github.com/polarispixels/bathys/milestone/3), for example the queue worker (#9).

## Open questions

None. (The domain was settled November 7, 2026: `bathys.polarispixels.com`, [ADR-0010](adr/0010-host-on-a-polarispixels-subdomain.md).)
