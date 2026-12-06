# Design: the JSON:API endpoints (Phase 1, step 1e, part one)

**Status:** Built in v0.11.0 (December 5, 2026) by [its plan](../plans/2026-12-05-api-endpoints.md), and frozen.
**Roadmap item:** [Phase 1, step 1e](../roadmap.md#phase-1-catalog)
**Builds on:** [the API contract design](2026-12-05-api-contract-design.md) and [`contracts/openapi.yaml`](https://github.com/polarispixels/bathys/blob/main/contracts/openapi.yaml) (what to build), [the application layer design](2026-12-05-application-layer-design.md) (the use cases to call), [issue #37](https://github.com/polarispixels/bathys/issues/37) (follow-ups from the contract review)

---

## Intent

Build the ten operations the contract describes, and prove with tests that every response matches the contract. After this step the catalog can be read and changed over HTTP by a signed-in session.

Step 1e ships in two releases. This one is the endpoints. The next is sign-in: passkey only, the account command, and the security headers ([#7](https://github.com/polarispixels/bathys/issues/7), [#8](https://github.com/polarispixels/bathys/issues/8), [#24](https://github.com/polarispixels/bathys/issues/24)). The order is deliberate: the endpoints can be built and tested without anyone signing in, and until an account exists in production nobody can reach them.

## Goals

1. Each of the ten operations exists under `/api`, requires the signed-in session, and calls exactly one use case.
2. Every success and error response is checked against `contracts/openapi.yaml` by a test that reads the contract itself.
3. Every error the contract names can be produced, with the right status, code, and pointer.
4. A book change that sends several parts and fails on one changes nothing.

## Non-goals

- Sign-in, the account, and security headers (the next release).
- Screens (step 1f). The shelf page stays as it is, and stays public until sign-in ships (spec decision 20).
- Paging, sorting, `include`, sparse fieldsets.

---

## Decisions (December 5, 2026)

Technical, so recommendations recorded here. Ryan approved the two development packages in decision 6 on December 5, 2026.

| # | Decision |
|---|---|
| 1 | **The routes live in `routes/api.php`, loaded inside the `web` middleware group under the `api` prefix.** The API signs in with the session cookie, so it needs the session and request-forgery middleware the `web` group already has. Laravel's stateless `api` group would have neither. Every route also carries `auth`. |
| 2 | **Three new pieces in the core.** `ShowBook` (find or `BookNotFound`). `ChangeBook`, which takes a `BookChanges` value, loads the book once, checks every part, applies them, and saves once. And `AddBook` now returns a `BookAdded` result that says whether a book was made or a wanted one moved, because the contract answers 201 for one and 200 for the other. The single-purpose use cases (`EditBook`, `MoveBook`, `SetDepth`, `CategorizeBook`, `UncategorizeBook`) stay: the MCP server in Phase 2 will call them one at a time. |
| 3 | **A request reader per write operation turns JSON into domain values.** It lives in `app/Http/Api/` and is the only place that knows both the document shape and the value objects. It collects every bad value instead of stopping at the first, so one answer lists all of them, each with a pointer. A member the contract does not name is one of those errors. Laravel form requests are not used: the rules already live in the value objects, and writing them a second time as validation strings would let the two drift. |
| 4 | **One class renders every API error.** `ApiErrorRenderer` maps exceptions to the contract's error documents for any request under `/api`: not signed in or a failed forgery check to 401, `BookNotFound`, `CategoryNotFound`, and an unknown or malformed address to 404, `BookAlreadyInCatalog`, `CategoryNameTaken`, and a mismatched `type` or `id` to 409, bad values to 422. Controllers throw and never build an error by hand. Anything unexpected is a 500 with code `server_error`, a plain message, and no detail (added to the contract during the build, contract version 0.3.0). A wrong method on a known address is answered 404. Routine refusals (404, 409, 422) are not written to the error log; a 500 is. |
| 5 | **Media types are accepted loosely and sent strictly.** Responses are always `application/vnd.api+json`. Requests may send that or `application/json`. JSON:API's 415 and 406 rules for media type parameters, and its 400 for `include`, `sort`, and `fields`, are not enforced: there is one client, ours, and it sends none of them. Unknown query parameters are ignored. |
| 6 | **Contract tests use `opis/json-schema` and a small helper of our own.** `tests/Support/Contract.php` loads `contracts/openapi.yaml`, finds the response schema for an operation and status, and validates the response body with opis, which implements the JSON Schema dialect OpenAPI 3.1 uses (`type: [string, 'null']`, `const`). It also checks the status is one the contract lists for that operation. The ready-made OpenAPI testing packages lean on OpenAPI 3.0 parsers. `symfony/yaml` is now required directly, since two tests read the contract with it. |
| 7 | **No rate limit on the API.** Every route needs the session, the sign-in routes have their own limits, and there is one user. Adding one later means adding a 429 to the contract first. |
| 8 | **Ids in addresses are checked by the route** (`whereUuid`), so a malformed id never reaches a controller and is answered 404 like a missing one. |

## The shape of the code

```
routes/api.php                         ten routes, auth, whereUuid
app/Http/Controllers/Api/
    BookController.php                 index, store, show, update, destroy
    CategoryController.php             index, store, update, destroy
    DepthLevelController.php           __invoke
app/Http/Api/
    ApiErrorRenderer.php               exception -> error document
    ApiError.php, InvalidDocument.php  one error; an exception carrying many
    JsonApiResponse.php                data + status + content type
    ReadsDocument.php (shared shape checks), ReadsBookAttributes.php (shared by the two below)
    ReadsNewBook.php, ReadsBookChange.php (returns ReadBookChange), ReadsCategory.php, ReadsBookFilter.php
app/Http/Resources/
    CategoryResource.php, DepthLevelResource.php    (BookResource exists)
core/Application/
    ShowBook.php, ChangeBook.php, BookChanges.php, BookAdded.php
tests/Support/Contract.php
tests/Feature/Api/
```

## How a change to a book stays whole

`BookChanges` records which parts were sent. "Not sent" and "sent as null" are different for the ISBN and the cover: null clears, absent leaves alone. `ChangeBook` then:

1. loads the book (`BookNotFound`);
2. if an ISBN was sent, checks no other book holds it (`BookAlreadyInCatalog`, as `EditBook` does);
3. if categories were sent, checks each exists (`CategoryNotFound`, which now carries the id so the renderer can point at the right entry);
4. applies every part to the book in memory;
5. saves once. The repository's save is one database transaction (step 1d).

Nothing is written before step 5, so a failure in steps 1 to 4 changes nothing.

## Error documents

| Case | Status | `code` | `source` |
|---|---|---|---|
| No session, or a failed forgery check | 401 | `unauthenticated` | none |
| No such book or category in the address; malformed id; unknown path under `/api` | 404 | `not_found` | none |
| A book given a category that does not exist | 404 | `not_found` | `pointer: /data/relationships/categories/data/N` |
| ISBN held by another book | 409 | `book_already_in_catalog` | `meta.existingBookId` |
| Category name in use | 409 | `category_name_taken` | `pointer: /data/attributes/name` |
| Wrong `type`, or `id` differs from the address | 409 | `id_mismatch` | `pointer: /data/type` or `/data/id` |
| A bad value, a missing required member, an unknown member, a body that is not a JSON object | 422 | `invalid_value` | `pointer` to the member |
| A bad filter value | 422 | `invalid_value` | `parameter: filter[depth]` |

`detail` is the domain exception's own message, which is written to be shown to a person.

## Edge cases

- `filter[category]` with an id no category has: an empty list. With a value that is not a UUID: 422.
- A filter sent blank is ignored. `filter[status]` defaults to `shelf`.
- `POST /books` with a wanted book's ISBN and status `shelf`: 200 and the existing book, with its own title.
- `PATCH` with no attributes and no relationships: 200 and the book unchanged.
- `PATCH` with `categories.data` listing the same id twice: treated as once.
- `DELETE` of something already gone: 404.
- A JSON body that does not parse: 422 with a pointer to the document root.

## What the build and the reviews changed

- **The contract gained a 500 response** (version 0.3.0). The plan said the contract would not be edited, but building the renderer showed it had no answer for an unexpected failure. The contract was changed first and the test then checked against it.
- **Lists have a size limit:** at most 50 authors and 100 categories on a book, in the contract (`maxItems`) and in the readers. Without one, a single request could build an error for each of 200,000 entries.
- **Follow-ups are in [#40](https://github.com/polarispixels/bathys/issues/40):** other HTTP errors (413, 429) are answered 500 until the contract names them; the three copies of the "ISBN held by another book" check; a closed CORS configuration; a backslash accepted in a cover address.

## Security notes

These endpoints take outside input, so the branch gets a `security-reviewer` pass as well as the usual review. Points it must check: every route requires the session; no error leaks a stack trace, SQL, or a path; request size and nesting are bounded by the value objects' limits and Laravel's defaults; the forgery check covers every write; ids from the body are never used in place of the id in the address.

## Out of scope

- A cover address pointing at a private host ([#32](https://github.com/polarispixels/bathys/issues/32)): nothing fetches a cover on the server yet.
- Titles made only of invisible characters ([#33](https://github.com/polarispixels/bathys/issues/33)).
