# Design: enrichment of every new book

**Date:** December 7, 2026
**Status:** Approved by Ryan in plan mode, December 7, 2026, including the `anthropic-ai/sdk` package
**Phase:** 2, at Ryan's request (spec decision 31)

## Intent

Ryan adds books by talking to Claude or OpenClaw. A new book arrives with a title and maybe an author, and then sits on the wishlist with a placeholder cover, no summary, and no categories. He wants every book "completely populated with all of the things": cover, summary, categories. He calls this enrichment.

His choices (December 7, 2026):
- **Bathys enriches books itself**, so it works the same from any client.
- **Results go straight onto the book.** No approval step. He fixes anything he dislikes afterwards.
- **Every new book is enriched as it is added.**

## Goals

- When a book is created, Bathys fills in its **ISBN, cover, summary, and categories**, within about a minute, with no further action from anyone.
- Enrichment **only fills empty fields.** Anything Ryan or a client already set is never overwritten.
- A command catches up books added before enrichment existed (26 wanted books and the shelf books with no cover).
- When Bathys can't be sure, it leaves the field empty. A wrong cover or an invented summary is worse than none.

## Non-goals

- Creating new categories. Enrichment picks from the categories Ryan already has, or none.
- Re-enriching books that already have the field, or refreshing summaries.
- A review screen, a queue worker, or retry schedules.
- Changing the title or authors Ryan gave.

## Anti-goals

- Tests reaching Anthropic or Open Library. Both sit behind ports, and the suite blocks stray HTTP.
- A page loading a cover from another site (spec decision 27). Covers are downloaded once and served by Bathys.
- An add that fails, or is slow, because enrichment failed. Enrichment runs after the reply and failures are logged, never shown.

## How it works

```
add-book (MCP, API, web)
   └─ AddBook use case: creates the book, then asks for enrichment (a port)
         └─ after the response is sent (Laravel defer):
               EnrichBook use case
                 ├─ CoverLibrary port  → Open Library: find the edition, download the cover once,
                 │                        store it in storage/app/public/covers, return its address (+ ISBN)
                 └─ BookDescriber port → Claude API: a 2–3 sentence summary and 0–2 of Ryan's categories,
                                          or "unknown" when the model doesn't know the book
               fills only the empty fields, saves through the repositories
```

- **Why a port on `AddBook`:** "every new book is enriched" is a domain rule, so it lives in the use case, not in each controller. Moving a wanted book to the shelf is not a new book and is not enriched.
- **Why `defer()` and not a queue:** a queue needs a worker and failure alerts on Forge (#9), which Bathys doesn't have yet. `defer()` runs the work in the same PHP process after the reply is sent. For one person adding a few books at a time this is enough. If enrichment later grows, the port's adapter changes to a queued job and nothing else does.
- **Covers:** Open Library search by title and author; a result counts only when its title matches (same normalization as the repeat-add rule) and it shares an author. The cover comes from that result's edition, `?default=false` so a missing cover is a 404 rather than a blank image. JPEG only, under 2 MB. That edition's ISBN fills an empty ISBN. Requests name a contact (`OPEN_LIBRARY_CONTACT`, set in Forge), are made once, and a refusal is not retried.
- **Summaries and categories:** one call to Claude Opus 5.5 with structured output: `{known: bool, summary: string|null, categories: string[]}`. The prompt gives the title, authors, and Ryan's category names, says what a summary is (what the book is about, not why one owns it; decision 28), and says to answer `known: false` rather than guess. Category names not in Ryan's list are dropped. Cost: about one to two cents per book.
- **Catch-up:** `php artisan bathys:enrich` enriches every book with an empty field, one at a time with a pause between books. Run by hand after the release.
- **Without a key** (local development, tests), the describer does nothing and covers still work, so nothing breaks.

## Changes to earlier decisions

- **Decision 27** said cover fetching "runs only when started by hand." With enrichment, adding a book fetches that one book's cover automatically. Bulk fetching (the catch-up) still runs only by hand.
- **Decision 28** said Ryan approved each summary. From now on summaries go straight on (decision 31). The book page already says a summary was drafted by Claude.

## Packages and configuration

- **New package: `anthropic-ai/sdk`** (the official Anthropic PHP SDK), which needs Ryan's approval. Guzzle is already installed.
- **Forge environment:** `ANTHROPIC_API_KEY` (Ryan pastes it in; never in the repo or chat) and `OPEN_LIBRARY_CONTACT`.

## Testing

- Core: `EnrichBook` fills only empty fields, ignores unknown categories, keeps the book unchanged when both ports return nothing; `AddBook` asks for enrichment of a new book and not of a moved one.
- Adapters: Open Library with `Http::fake` (match, no match, a 404 cover, a non-image, an oversized file); the Claude describer with a fake Guzzle transporter (known, unknown, refusal, an API error).
- The suite turns on `Http::preventStrayRequests()`, so any real call fails a test.
- Feature: the catch-up command, and an MCP add that triggers enrichment through the fake ports.
