# Design: the API contract for Phase 1 (step 1c)

**Status:** Built in v0.9.0 (December 5, 2026) by [its plan](../plans/2026-12-05-api-contract.md), and frozen.
**Roadmap item:** [Phase 1, step 1c](../roadmap.md#phase-1-catalog)
**The contract itself:** [`contracts/openapi.yaml`](https://github.com/polarispixels/bathys/blob/main/contracts/openapi.yaml)
**Builds on:** [the application layer design](2026-12-05-application-layer-design.md) (the use cases each endpoint calls), [ADR-0005](../adr/0005-spec-driven-design-with-an-api-contract.md) (contract first), [ADR-0008](../adr/0008-web-ui-shares-the-api-contract.md) (the web UI shares it)

---

## Intent

Write down, before any endpoint exists, exactly what a client may ask Bathys for and what comes back. Step 1b made every catalog action a use case; this step gives each one an address and a shape. Step 1e then builds the endpoints to match, with tests that compare real responses to this document, and step 1f builds screens on TypeScript types generated from it.

## Goals

1. Every use case from step 1b is reachable through one endpoint in the contract, and every rule a client can break has a named error.
2. The limits the domain enforces (title 500 characters, author 200, category name 100, cover address 2,000, depth 0 to 5) appear in the contract, so a client can check before sending ([#22](https://github.com/polarispixels/bathys/issues/22)).
3. The one place a book already leaves the app, the shelf page's props, matches the new book shape now, so the contract never describes a shape the web UI does not get.

## Non-goals

- Building endpoints, validation, or sign-in (step 1e). Contract tests (1e). Screens (1f).
- Title search and ISBN lookup against Open Library (1g adds its own paths).
- Paging, sorting options, and sparse fieldsets. A personal catalog is small.

---

## Decisions (December 5, 2026)

All technical, so all recommendations recorded here. The product rules they carry come from the spec.

| # | Decision |
|---|---|
| 1 | **Ten operations on three resources.** Books: list, add, show, change, remove. Categories: list, add, rename, remove. Depth levels: list. |
| 2 | **One `PATCH /books/{id}` changes anything about a book.** A client sends only what changes. The endpoint maps the parts to use cases: descriptive fields to `EditBook`, `status` to `MoveBook`, `depth` to `SetDepth`, the `categories` relationship to `CategorizeBook` and `UncategorizeBook`. The alternative, one endpoint per action, is closer to the use cases but gives a phone screen five calls to learn instead of one. |
| 3 | **A book's categories are a JSON:API relationship holding ids,** replaced as a whole list when sent. Names come from `GET /categories`. There is no `include`, and no separate relationship endpoints. |
| 4 | **Adding a book answers 201 when it made one and 200 when a wanted book moved to the shelf** (spec decision 23). The status code is how a client tells the two apart. A refused repeat is 409 with code `book_already_in_catalog` and the id of the book already there. Step 1e needs `AddBook` to report which happened; it will return a small result value. |
| 5 | **Depth travels as a number, 0 to 5.** The names and one-line meanings are served by `GET /depth-levels`, read from the `Depth` enum, so the web UI, and later the MCP server, show the same words without copying them. |
| 6 | **The ISBN comes back in its 13-digit form and goes in as typed.** Input accepts ISBN-10 or ISBN-13 with hyphens or spaces; output is always 13 digits. Two schemas (`IsbnInput`, `Isbn`) say so. |
| 7 | **Errors are JSON:API error objects with a fixed set of codes:** `unauthenticated` (401, also a failed request-forgery check), `not_found` (404, also an id that is not a UUID), `book_already_in_catalog`, `category_name_taken`, and `id_mismatch` (409; the last is JSON:API's rule for a `type` or `id` that does not match the address), `invalid_value` (422, one error per bad value, each with a pointer to it; a member the contract does not name is one of these). `detail` carries the domain's own message, which is written to be shown to a person. |
| 8 | **Every endpoint requires the signed-in session.** There is one user. The shelf page stays public until sign-in exists (spec decision 20); from step 1e nothing is public. |
| 9 | **`GET /books/{id}` needs a use case that does not exist yet** (`ShowBook`: find or `BookNotFound`). Step 1e adds it with the endpoint. |
| 10 | **No separate OpenAPI linter for now.** `npm run contract:types` already parses the whole document and fails on a broken reference, and `composer ci:check` fails when the generated types are stale. Step 1e's contract tests check real responses against it. A linter (Redocly CLI or Spectral) can be added if those two leave a gap. |
| 11 | **`BookResource` emits the full book shape now:** ISBN, cover, depth, and the categories relationship. Postgres does not store those until step 1d, so today they come out as `null`, `0`, and an empty list, which is the truth about what is stored. |

## The endpoints

| Method and path | Use case | Success | Errors |
|---|---|---|---|
| `GET /books` | `ListBooks` | 200, a list | 401, 422 |
| `POST /books` | `AddBook` | 201 made, 200 moved from the wishlist | 401, 409, 422 |
| `GET /books/{id}` | `ShowBook` (1e) | 200 | 401, 404 |
| `PATCH /books/{id}` | `EditBook`, `MoveBook`, `SetDepth`, `CategorizeBook`, `UncategorizeBook` | 200 | 401, 404, 409, 422 |
| `DELETE /books/{id}` | `RemoveBook` | 204 | 401, 404 |
| `GET /categories` | `ListCategories` | 200, a list | 401 |
| `POST /categories` | `AddCategory` | 201 | 401, 409, 422 |
| `PATCH /categories/{id}` | `RenameCategory` | 200 | 401, 404, 409, 422 |
| `DELETE /categories/{id}` | `RemoveCategory` | 204 | 401, 404 |
| `GET /depth-levels` | none (the `Depth` enum) | 200, six levels | 401 |

List filters on `GET /books`: `filter[status]` (default `shelf`), `filter[category]`, `filter[depth]`, `filter[author]`, `filter[text]`, the four parts of `BookFilter`.

## Edge cases the contract settles

- A `PATCH` that sends several parts and fails on one changes nothing. A missing category or a repeated ISBN can only be found inside a use case, so step 1e adds one `ChangeBook` use case that loads the book once, checks every part, applies them, and saves once ([#37](https://github.com/polarispixels/bathys/issues/37)).
- `isbn: null` and `coverUrl: null` clear the value; leaving the member out leaves it alone.
- Giving a book a category id that does not exist is 404, not 422: the value is well formed, the thing is missing. The error's pointer names the category, so a client can tell it from a missing book.
- A filter naming a category that does not exist gives an empty list. A filter sent blank is ignored. Category order on a book carries no meaning.
- `POST /categories` sends no `Location` header, because there is no address for one category to read.
- A wanted book moved by `POST /books` keeps its own title and details; the response shows them, so a client can see that what it typed was not used.
- An unknown filter value (a depth of 7, a status of "lent") is 422 with `source.parameter`.

## Out of scope

- How `PATCH` is validated and made atomic (1e, 1d).
- Rate limits and API tokens. The session cookie is the only way in for Phase 1; the MCP server (Phase 2) runs inside the app and calls use cases directly ([ADR-0009](../adr/0009-mcp-server-inside-laravel.md)).

## Changes to other documents

- `docs/ai-tooling.md`: the "OpenAPI linter: choose at 1c" open item is resolved by decision 10.
- `CHANGELOG.md`, `docs/roadmap.md`: on release. Closes #22.
