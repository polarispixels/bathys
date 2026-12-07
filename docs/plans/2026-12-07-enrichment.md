# Plan: enrichment of every new book (v0.19.0)

Design: [`docs/designs/2026-12-07-enrichment-design.md`](../designs/2026-12-07-enrichment-design.md). Branch: `feat/enrichment`.

## Global Constraints

- The dependency rule: `core/` imports no `Illuminate\`, `App\`, or `Anthropic\`. New ports live in `core/Ports/`.
- Test first. Tests make zero external calls: Open Library through `Http::fake`, Claude through a fake transporter, and every other test binds fake ports.
- Enrichment only fills empty fields, and never creates categories.
- No secret values anywhere: `ANTHROPIC_API_KEY` and `OPEN_LIBRARY_CONTACT` are referenced by name only.
- Plain writing, no em dashes. `composer ci:check` must pass before each commit (run alone, never piped).

## Review Focus

- Nothing an outside service returns reaches a page unchecked: the cover must be a real JPEG under 2 MB, the summary passes `Summary`, the ISBN passes `Isbn`.
- A failure in either service never breaks an add.
- `reviewer` and `security-reviewer` (external input and a new secret).

### Task 1: Core: ports, `EnrichBook`, and `AddBook` asking for it (implementer)

- `core/Ports/CoverLibrary.php`: `coverFor(Title, list<Author>, ?Isbn): ?FoundCover` (`FoundCover`: `CoverUrl`, `?Isbn`).
- `core/Ports/BookDescriber.php`: `describe(Title, list<Author>, list<string> $categoryNames): ?BookDescription` (`?Summary`, `list<string>` category names).
- `core/Ports/EnrichmentRequests.php`: `request(BookId): void`.
- `core/Application/EnrichBook.php`: loads the book, fills empty ISBN and cover, empty summary, and categories only when the book has none (names matched case-insensitively to existing categories, at most two); saves. Missing book: no-op.
- `AddBook` takes `EnrichmentRequests` and calls it after saving a new book, not after a move.
- Core tests with in-memory fakes. Update every `AddBook` construction in tests.

### Task 2: Adapters (implementer)

- `composer require anthropic-ai/sdk` (after Ryan approves).
- `app/Adapters/Enrichment/OpenLibraryCovers.php`: Laravel `Http`, contact in the User-Agent from config, search then cover download (`?default=false`), JPEG check and 2 MB limit, stored on the `public` disk as `covers/{bookId}.jpg`, address built from `APP_URL`. Returns null on any failure.
- `app/Adapters/Enrichment/ClaudeDescriber.php`: the SDK client with a Guzzle transporter (timeout 60 s), `claude-opus-5-5`, effort `low`, structured output `{known, summary, categories}`; handles `refusal` and API errors by returning null; returns null when no key is configured.
- `app/Adapters/Enrichment/DeferredEnrichment.php`: `defer()` runs `EnrichBook`; catches and logs any `Throwable`.
- Bindings in `AppServiceProvider`; `config/services.php` entries; `.env.example` lines without values.
- `Http::preventStrayRequests()` in the base `TestCase`; tests bind a no-op `EnrichmentRequests` by default.
- Adapter tests as listed in the design.

### Task 3: Catch-up command and wiring checks (implementer)

- `php artisan bathys:enrich` (all books with an empty field) and `bathys:enrich {id}`; one second between books; prints one line per book.
- Feature tests: the command with fake ports; an MCP `add-book` that ends with the book enriched through fake ports.

### Task 4: Docs (top-level session)

- ADR-0014: enrichment through ports, Claude through the official SDK, run with `defer()` rather than a queue.
- Spec: decision 31 completed, 27 and 28 amended. Deployment doc: the two Forge variables and the catch-up command. CHANGELOG, roadmap, README, version 0.19.0, MCP server version.

### Task 5: Review and release (top-level session)

- `reviewer` and `security-reviewer`; fixes; merge, tag, deploy, confirm 0.19.0 live.
- Ryan adds `ANTHROPIC_API_KEY` and `OPEN_LIBRARY_CONTACT` in Forge (Environment); then run the catch-up on the server and check a few books.
