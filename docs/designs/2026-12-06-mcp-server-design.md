# Design: manage the catalog from Claude and OpenClaw (MCP)

**Date:** December 6, 2026
**Status:** Approved by Ryan, December 6, 2026 ("What you've described is a great start, yes I approve. Let's build it.")
**Phase:** 2, pulled ahead of the rest of step 1f at Ryan's request

## Intent

Ryan wants to tell Claude or OpenClaw "add these to my wishlist if I don't own them," "I bought Atomic Habits," or "I've read Deep Work all the way through," and have Bathys change. Today an agent can draft a list, but someone still loads it by hand. He named this one of the highest-value things Bathys can do for him.

## Goals

- One MCP server at `https://bathys.polarispixels.com/mcp` that works from the **Claude app (claude.ai)**, **Claude Code**, and **OpenClaw**.
- Claude can **search and read** the catalog, **add** books (wanted or on the shelf), and **edit** them: details, summary, status, depth, and categories.
- Adding a book Bathys already holds is refused with the matching book named, so "add these if I don't own them" needs no checking by hand.
- Connecting a client is a sign-in with Ryan's passkey and one Approve button. No secret is copied anywhere.

## Non-goals

- Removing books, hiding books, or creating, renaming, or removing categories through MCP (Ryan's choice: no destructive powers in the first version).
- A local (stdio) transport. A local server would talk to the local database, not Ryan's catalog.
- Title search and barcode lookup against Open Library (still step 1f/1g work).
- The wishlist page. It is still to come; MCP is how the wishlist is managed until then.

## Anti-goals

- Claude being able to delete or quietly overwrite data Ryan cannot get back.
- Anyone other than Ryan reaching the tools. Every tool call needs Ryan's approval of that client.
- A second way to change books with its own rules. MCP tools call the same use cases as the web and the API.

## Approaches

| | How a client signs in | Claude app | Claude Code | OpenClaw | Cost |
|---|---|---|---|---|---|
| **OAuth through Passport (chosen)** | Opens a Bathys page; Ryan signs in with his passkey and presses Approve | yes | yes | yes | Two packages (`laravel/mcp` in production, `laravel/passport`), OAuth tables, signing keys on the server |
| A secret token (Sanctum or custom) | Ryan pastes a long-lived token into each client | **no** (the app requires OAuth) | yes | yes | Smallest, but fails one of the three clients and puts a secret in client configs |
| A separate MCP program calling the API | Either of the above | | | | Rejected by [ADR-0009](../adr/0009-mcp-server-inside-laravel.md): a second deployable that duplicates the core |

Ryan chose OAuth and approved the two packages and the new tables. Recorded in [ADR-0013](../adr/0013-mcp-sign-in-with-oauth-through-passport.md).

## Decisions

**Ryan's (product):**

1. Tools: search and list books, see one book, list categories, add a book, edit a book (details, summary, status, depth, categories). No remove, no hide, no category management.
2. A repeat add is refused, naming the book that matches.

**Claude's (technical, recorded here and in ADR-0013):**

3. **Five tools**, not one per use case, so the model has few choices to make:
   - `search-books`: status (`shelf`, `wanted`, or both), text in title or author, category name, depth. Returns the matching books.
   - `get-book`: one book by id.
   - `list-categories`: every category, with how many books each holds.
   - `add-book`: title (required), authors, status (required, so Claude always says which), ISBN, summary, depth, category names.
   - `update-book`: id plus any of title, authors, ISBN, summary, status, depth, category names (the list replaces the book's categories).
4. **Answers use the contract's shapes** ([ADR-0008](../adr/0008-web-ui-shares-the-api-contract.md), [ADR-0009](../adr/0009-mcp-server-inside-laravel.md)): a book is the JSON:API `BookResource` document, with its categories alongside as `included`, so Claude sees the names, not only ids.
5. **Categories are named, not numbered,** in tool inputs. A name that does not exist is refused with the list of names that do. Claude cannot create one.
6. **What counts as "already in the catalog"** (new spec decision 30, applies to every way of adding, not only MCP):
   - the same ISBN (as today, decision 23), or
   - the same title, ignoring case and spacing, **and** an author in common, or no authors on either book.
   Two books may share a title when their authors differ (*Meditations* by Marcus Aurelius and a different *Meditations*). As with ISBNs, adding for the shelf a book that is on the wishlist **moves it to the shelf** ("I bought Atomic Habits"); any other repeat is refused.
7. **Summaries become editable** through a `summary` field on the existing `ChangeBook` use case. The page's note "drafted by Claude" stays true: through MCP, Claude writes them. Who wrote a summary once Ryan can edit one by hand stays [#45](https://github.com/polarispixels/bathys/issues/45).
8. **Sign-in:** `laravel/mcp`'s `Mcp::oauthRoutes()` with Passport, as Laravel documents. A client registers itself, sends Ryan to `/oauth/authorize`; if he is signed out, Fortify's sign-in page (passkeys) comes first, then the Approve screen. Tokens use Passport's defaults. The MCP route is `auth:api` plus the existing `throttle:api` limit.
9. **Web transport only.** ADR-0009 kept stdio open; ADR-0013 drops it for now (a local process would edit a local database).
10. **Signing keys** live in the shared `storage/` on the server. The deploy script creates them once if missing (`passport:keys`), so no secret passes through the repository, a command line, or chat.

## Edge cases

- A tool called with an unknown book id: an error naming the id, nothing changes.
- An invalid ISBN, a blank title, a depth outside 0 to 5, an unknown status: refused with the domain's own message, nothing changes.
- `update-book` with no fields: refused ("nothing to change").
- Adding a book Ryan has on the shelf, for the wishlist: refused, naming the shelf book (it is already owned).
- A client whose token was revoked or expired: 401, and the client signs in again.

## Production

- New tables (Passport's `oauth_*`): additive, approved by Ryan with the packages.
- Deploy script gains one line; Forge's copy of the script must be updated once (see the plan).
- Ryan connects each client once; the steps go in a new page, [`docs/mcp.md`](../mcp.md).
- Release: v0.17.0.
