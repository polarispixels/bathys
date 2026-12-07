# MCP Server Implementation Plan

> **For agentic workers:** REQUIRED SUB-SKILL: Use superpowers:subagent-driven-development (recommended) or superpowers:executing-plans to implement this plan task-by-task. Steps use checkbox (`- [ ]`) syntax for tracking.

**Goal:** Claude (app, Code) and OpenClaw can search, add, and edit Ryan's books through an MCP server at `/mcp`, signed in by OAuth with his passkey.

**Architecture:** `laravel/mcp` web server in `app/Mcp/`, a driving adapter beside the controllers. Tools call the core's use cases and answer with the JSON:API resources. Passport provides OAuth 2.1 through `Mcp::oauthRoutes()`. One new core rule (repeat adds by title) and one new core capability (editing a summary).

**Tech Stack:** Laravel 13, `laravel/mcp` ^1.3, `laravel/passport` ^13, Fortify passkeys, Pest.

**Spec:** [`docs/designs/2026-12-06-mcp-server-design.md`](../designs/2026-12-06-mcp-server-design.md)

## Global Constraints

- `core/` stays framework-free; MCP tools and controllers call use cases, never repositories, adapters, or record models. Add `App\Mcp` to the HTTP-layer architecture rule; plant a violation once to see it fail, then remove it.
- Tests make no network calls. Use `Server::tool(...)` and `Server::actingAs(...)` for tools, `Passport::actingAs(...)` for HTTP.
- `PublicSurfaceTest` must stay meaningful: OAuth discovery, registration, and token routes may be public; `/mcp` and `/oauth/authorize` must not be usable signed out.
- No em dashes. No secrets in files or commands.
- Before each commit: `vendor/bin/pint --dirty --format agent`, then `composer ci:check` on its own (never piped).

## Review Focus

1. A request to `/mcp` without a valid token is refused (401 with a `WWW-Authenticate` pointing at the resource metadata). Task 2.
2. `/oauth/authorize` signed out goes to sign-in, never straight to approval. Task 2.
3. No tool can remove a book, hide one, or create a category. A category name that does not exist is refused. Task 3.
4. Every refusal from the core (bad ISBN, blank title, unknown id, repeat add) becomes a tool error, never a 500, and changes nothing. Task 3.

### Task 1: Core: repeat adds by title, editable summary (implementer)

**Files:** `core/Application/AddBook.php`, `core/Application/BookAlreadyInCatalog.php`, `core/Application/BookChanges.php`, `core/Application/ChangeBook.php`, tests in `tests/Core/`, `contracts/openapi.yaml` (the 409 description on `POST /books`, plus `info.version` patch bump).

- [ ] Failing core tests, then code, for spec decision 30 in `AddBook`: a book already holds the same title (compare `Text::normalize` then lowercase) **and** shares an author (`Author::equals`) or either book has no authors.
  - Existing is wanted and the add is for the shelf: move it to the shelf, return `BookAdded::movedFromWishlist` (mirrors the ISBN rule; the new details are dropped, as for ISBN).
  - Otherwise throw `BookAlreadyInCatalog::sameTitle($existing)` with a message naming the existing book's title, authors, and status.
  - Same title, different authors on both sides: added.
  - The ISBN rule runs first and is unchanged.
- [ ] Failing tests, then code: `BookChanges::withSummary(?Summary)` (null clears; not calling keeps), applied by `ChangeBook` through `Book::summarize`. Check `BookChanges` has an "is empty" notion if one exists; if not, don't add one here.
- [ ] Contract: describe the title rule on `POST /books` 409. Run `npm run contract:types` and commit any change.
- [ ] Commit `feat(core): refuse repeat adds by title; summaries can change`.

### Task 2: OAuth sign-in and an empty MCP server (implementer)

**Files:** `composer.json`, Passport migrations and config, `app/Models/User.php`, `config/auth.php`, `app/Providers/AppServiceProvider.php`, `routes/ai.php`, `app/Mcp/Servers/BathysServer.php`, published `resources/views/mcp/authorize.blade.php`, `deploy/forge-deploy.sh`, tests.

- [ ] `composer require laravel/mcp:^1.3 laravel/passport:^13` (Ryan approved both, December 6, 2026). Use `search-docs` for Passport 13 installation; publish its migrations, do not create personal-access or password clients (clients register themselves).
- [ ] `User` implements `Laravel\Passport\Contracts\OAuthenticatable` with `HasApiTokens`. Add an `api` guard (driver `passport`). Keep `web` the default guard.
- [ ] `php artisan vendor:publish --tag=mcp-views`; `Passport::authorizationView(fn ($parameters) => view('mcp.authorize', $parameters))` in `AppServiceProvider::boot`.
- [ ] `routes/ai.php`: `Mcp::oauthRoutes();` and `Mcp::web('/mcp', BathysServer::class)->middleware(['auth:api', 'throttle:api']);`. `BathysServer` has a name, version from `package.json` if simple (else a constant), instructions telling the model what Bathys is (Ryan's personal development and business library; status `shelf` = owned, `wanted` = wishlist; depth 0 to 5 per Adler), and no tools yet.
- [ ] Tests: `/mcp` without a token is 401 and names the protected-resource metadata; with `Passport::actingAs($user, ['mcp:use'])` an `initialize` call succeeds; the discovery documents answer; `GET /oauth/authorize` signed out redirects to `login`. Update `PublicSurfaceTest`'s public list for the discovery, registration, and token routes only.
- [ ] `deploy/forge-deploy.sh`: before `artisan optimize`, `[ -f storage/oauth-private.key ] || $FORGE_PHP artisan passport:keys --no-interaction` (storage is the shared directory, so keys survive releases). Check `.gitignore` covers `storage/*.key`.
- [ ] Commit `feat(mcp): OAuth sign-in through Passport and an empty MCP server`.

### Task 3: The five tools (implementer)

**Files:** `app/Mcp/Tools/{SearchBooks,GetBook,ListCategories,AddBook,UpdateBook}Tool.php`, `app/Mcp/Servers/BathysServer.php`, a small `app/Mcp/` helper for turning core exceptions into tool errors and category names into ids, `tests/Architecture/CoreDependencyTest.php`, `tests/Feature/Mcp/*`.

- [ ] Every answer is `Response::structured([...])` holding the JSON:API document: `data` from `BookResource` (one or a list), `included` the `CategoryResource`s those books reference. `list-categories` adds a book count per category.
- [ ] `search-books`: optional `status` (`shelf`, `wanted`, `any`; default `any`), `text`, `category` (name, matched ignoring case and spacing), `depth` (0 to 5). Calls `ListBooks` (once per status for `any`) with a `BookFilter`. Unknown category name: tool error listing the names that exist.
- [ ] `get-book`: `id` (uuid). Calls `ShowBook`.
- [ ] `add-book`: `title` (required), `status` (required, `shelf` or `wanted`), optional `authors` (list), `isbn`, `summary`, `depth`, `categories` (names). Calls `AddBook`; if extra fields were given and the book was created (not moved), applies them with `ChangeBook`. When moved from the wishlist, say so in the text. Repeat: tool error with the core's message and the matching book's id.
- [ ] `update-book`: `id` (required) plus any of `title`, `authors`, `isbn` (empty string or null clears), `summary` (null clears), `status`, `depth`, `categories` (names; replaces the set). No fields: tool error. Calls `ChangeBook`.
- [ ] Mark `search-books`, `get-book`, `list-categories` read-only with the tool annotations; none of the tools is destructive.
- [ ] Domain refusals (`InvalidValue`, `BookNotFound`, `BookAlreadyInCatalog`, `CategoryNotFound`) become `Response::error(message)`; nothing is saved.
- [ ] Architecture: `App\Mcp` joins the "calls use cases, never repositories, adapters, or records" rule. Plant a violation once, see it fail, remove it.
- [ ] Tests per tool, through `BathysServer::actingAs($user)->tool(...)`: the happy path, each refusal above, and "I bought it" (a wanted book added for the shelf moves). A test that the server lists exactly these five tools.
- [ ] Commit `feat(mcp): search, read, add, and edit books`.

### Task 4: Docs and release prep (top-level session)

- [ ] ADR-0013 (OAuth through Passport, web transport only); ADR-0009 status note; ADR index.
- [ ] Spec: decision 30 (repeat adds by title), Phase 2 started, version bump. `docs/mcp.md`: connecting the Claude app, Claude Code, and OpenClaw, and what the tools do. `docs/deployment.md`: Passport keys. Roadmap, README, CHANGELOG `[0.17.0]`, `package.json`.

### Task 5: Review and release (top-level session)

- [ ] `reviewer` and `security-reviewer` on the branch; fix what holds up.
- [ ] Release checklist from `CLAUDE.md`. Update Forge's copy of the deploy script before merging (otherwise the first deploy has no keys and `/oauth/token` fails).
- [ ] Confirm the live version, then `/.well-known/oauth-protected-resource` and a 401 from `/mcp`.
- [ ] Ryan connects one client; a search returns his books.
