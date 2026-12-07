# ADR-0014: Enrichment Runs Through Ports, After the Response

- **Status:** Accepted
- **Date:** December 7, 2026
- **Decided by:** Ryan Grissinger, on Claude's recommendation (he approved the plan and the `anthropic-ai/sdk` package)
- **Related:** [enrichment design](../designs/2026-12-07-enrichment-design.md), [spec decision 31](../spec.md#decisions-log), [ADR-0013](0013-mcp-sign-in-with-oauth-through-passport.md)

## Context

Ryan wants every new book filled in automatically: cover, ISBN, summary, categories (spec decision 31). Books arrive from MCP clients, the API, and later the web screens. The cover comes from Open Library, and the summary and categories come from Claude. Both are outside services that can be slow, fail, or know nothing about a book. Bathys has no queue worker on Forge yet ([#9](https://github.com/polarispixels/bathys/issues/9)).

## Decision

- **The rule lives in the core.** `AddBook` asks the `EnrichmentRequests` port to enrich every book it creates, but not one moved from the wishlist to the shelf. `EnrichBook` fills only empty fields, and never creates a category. Open Library and Claude are behind two ports, `CoverLibrary` and `BookDescriber`.
- **Claude through the official SDK** (`anthropic-ai/sdk`), with model `claude-opus-5-5`, effort `low`, and a JSON-schema answer `{known, summary, categories}`. "Not known" leaves the fields empty.
- **The work runs after the response,** with Laravel's `defer()`, in the same PHP process. Failures are logged, never shown, and never undo the add.
- **Covers are downloaded once** into the shared `storage/app/public/covers/` and served by Bathys (spec decision 27). A cover is accepted only when the title and an author match, and only a real JPEG under 2 MB.
- **Tests never reach either service.** The base test case blocks stray HTTP and binds fakes for both ports.

## Reasoning

- **One rule, every client.** If each controller or tool had to remember to enrich, one would forget. In the use case, the rule can't be skipped.
- **`defer()` instead of a queue.** A queue needs a worker, its PHP version kept in step, and failure alerts. That is real setup for one person adding a few books at a time. If enrichment outgrows this, only the `EnrichmentRequests` adapter changes.
- **The SDK instead of hand-built HTTP.** The official client handles headers, versions, retries, and error types. Its cost is one package.
- **Opus at low effort.** Summaries need judgment about whether the model truly knows a book. At about one to two cents per book, the better model costs little.

## Consequences

- Production needs `ANTHROPIC_API_KEY` and `OPEN_LIBRARY_CONTACT` in Forge. Without them, enrichment quietly skips those steps.
- A failed enrichment leaves fields empty. `php artisan bathys:enrich` fills them later.
- A PHP-FPM worker is busy for a few seconds after each add.
