# The JSON:API Endpoints (Step 1e, Part One) Implementation Plan

> **For agentic workers:** REQUIRED SUB-SKILL: Use superpowers:subagent-driven-development (recommended) or superpowers:executing-plans to implement this plan task-by-task. Steps use checkbox (`- [ ]`) syntax for tracking.

**Goal:** The ten operations in `contracts/openapi.yaml` exist under `/api`, behind the session, each proven against the contract by a test.

**Architecture:** Controllers in `app/Http/Controllers/Api/` read a JSON:API document into domain values through a reader class, call one use case, and return a resource. One renderer turns exceptions into the contract's error documents. Three additions to the core make the contract's promises possible.

**Tech Stack:** Laravel 13, Pest, `opis/json-schema` (dev), `symfony/yaml` (dev).

**Spec:** [`docs/designs/2026-12-05-api-endpoints-design.md`](../designs/2026-12-05-api-endpoints-design.md) and `contracts/openapi.yaml`. The contract wins over this plan and over the code.

## Global Constraints

- The contract is not edited in this plan. If the code cannot match it, stop and report.
- `core/` never imports `Illuminate\`, `Laravel\`, `Inertia\`, or `App\`. Controllers call use cases, never repositories, adapters, or records. Never weaken an architecture test.
- Every route requires `auth` and sits in the `web` middleware group under the `api` prefix.
- Every response body from `/api`, success or error, has content type `application/vnd.api+json`, except 204 (no body).
- Every Feature test of an endpoint asserts the response against the contract with `Tests\Support\Contract`.
- Core tests build plain domain objects with the in-memory doubles; no framework.
- Tests make no external calls.
- No em dashes in comments or docs. Comments explain why, where a learner would get stuck.
- Before each commit: `vendor/bin/pint --dirty --format agent`, then `composer ci:check` on its own (never piped). Local Postgres must be up.

## Review Focus

1. A request without a session gets 401 as an error document on every one of the ten routes, never a redirect to `/login` and never data. Pinned in Task 2 with a dataset over all ten.
2. A `PATCH /books/{id}` that sends a good title and a category that does not exist changes nothing: the title in the database is the old one. Pinned in Task 3.
3. Every bad value in one request is reported, each with its own pointer (a blank title and a bad ISBN give two errors). Pinned in Task 3.
4. `isbn: null` clears the ISBN; leaving `isbn` out keeps it. Pinned in Tasks 1 and 3.
5. An error never carries an exception class, file path, SQL, or trace, with `APP_DEBUG` on or off. Pinned in Task 2.

---

### Task 1: The core's three additions

**Files:**
- Create: `core/Application/ShowBook.php`, `core/Application/BookAdded.php`, `core/Application/BookChanges.php`, `core/Application/ChangeBook.php`, and a test for each new class in `tests/Core/Application/`
- Modify: `core/Application/AddBook.php`, `core/Application/CategoryNotFound.php`, `tests/Core/Application/AddBookTest.php`, and every caller of `AddBook::execute` (`database/seeders/ShelfSeeder.php`, tests under `tests/Feature/`)

**Interfaces (produces):**
- `ShowBook::execute(BookId $id): Book` (throws `BookNotFound`).
- `BookAdded` (final readonly): `book(): Book`, `wasMovedFromWishlist(): bool`; named constructors `BookAdded::created(Book $book)`, `BookAdded::movedFromWishlist(Book $book)`.
- `AddBook::execute(...)`: same parameters, now returns `BookAdded`.
- `CategoryNotFound::categoryId(): CategoryId`.
- `BookChanges` (final, immutable): `BookChanges::none()`, then `withTitle(Title)`, `withAuthors(list<Author>)`, `withIsbn(?Isbn)`, `withCoverUrl(?CoverUrl)`, `withStatus(Status)`, `withDepth(Depth)`, `withCategories(list<CategoryId>)`, each returning a new instance. `isEmpty(): bool`. How it remembers "sent as null" versus "not sent" is yours to choose; the tests below fix the behavior.
- `ChangeBook::__construct(BookRepository $books, CategoryRepository $categories)`, `execute(BookId $id, BookChanges $changes): Book`. Throws `BookNotFound`, `BookAlreadyInCatalog` (the ISBN is held by a different book), `CategoryNotFound`. Order: load, check ISBN, check every category, apply all, save once.

- [ ] **Step 1: Write the tests.** `ShowBookTest`: finds a book; throws for an unknown id. `AddBookTest`: a new book reports `wasMovedFromWishlist() === false`; adding a wanted book's ISBN for the shelf reports `true` and returns the existing book; existing tests updated to read `->book()`. `ChangeBookTest`: changes only the title and leaves the rest; changes every part at once; `withIsbn(null)` clears the ISBN and no `withIsbn` keeps it (same pair for the cover); `withCategories([])` empties the categories and no `withCategories` keeps them; `withCategories` replaces the whole list and repeats count once; the book's own ISBN sent again is not a conflict; another book's ISBN throws `BookAlreadyInCatalog` and the title sent alongside is not saved; an unknown category throws `CategoryNotFound` carrying that id and the title sent alongside is not saved (read the book back from the repository to prove it); an unknown book throws `BookNotFound`; empty changes return the book unchanged; moving to the wishlist and back works through `withStatus`.
- [ ] **Step 2: Run** `php artisan test --compact --testsuite=Core`. Expected: FAIL (classes missing).
- [ ] **Step 3: Implement.** Use the `Book` methods that exist (`retitle`, `assignIsbn`, `changeCover`, `moveToShelf`, `moveToWishlist`, `categorize`, `uncategorize`, `setDepth`); read `core/Domain/Book/Book.php` and `EditBook.php` first for how authors and clearing are done today. If `Book` lacks a method `ChangeBook` needs, add it to `Book` with its own test rather than working around it.
- [ ] **Step 4: Run** `composer ci:check`. Expected: PASS.
- [ ] **Step 5: Commit** `feat(core): ShowBook, ChangeBook, and an AddBook result that says what happened`.

### Task 2: The contract helper, the error renderer, and the read endpoints

**Files:**
- Create: `tests/Support/Contract.php`, `tests/Feature/Api/ContractHelperTest.php`, `routes/api.php`, `app/Http/Api/ApiError.php`, `app/Http/Api/InvalidDocument.php`, `app/Http/Api/ApiErrorRenderer.php`, `app/Http/Api/JsonApiResponse.php`, `app/Http/Api/ReadsBookFilter.php`, `app/Http/Resources/CategoryResource.php`, `app/Http/Resources/DepthLevelResource.php`, `app/Http/Controllers/Api/BookController.php` (`index`, `show`), `app/Http/Controllers/Api/CategoryController.php` (`index`), `app/Http/Controllers/Api/DepthLevelController.php`, `tests/Feature/Api/ReadBooksTest.php`, `tests/Feature/Api/ReadCategoriesAndDepthTest.php`, `tests/Feature/Api/ApiErrorsTest.php`
- Modify: `bootstrap/app.php` (load `routes/api.php` inside the web group with prefix `api`; hand `/api` exceptions to `ApiErrorRenderer`), `tests/Architecture/CoreDependencyTest.php` only if a rule needs to name a new namespace (never loosen one)

**Interfaces:**
- Consumes: `ShowBook` from Task 1; `ListBooks::execute(Status, ?BookFilter)`, `ListCategories`, `Depth::label()`, `Depth::description()`.
- Produces:
  - `Tests\Support\Contract::assertResponseMatches(\Illuminate\Testing\TestResponse $response, string $operationId): void`. Fails if the response's status is not listed for that operation, if the content type is not `application/vnd.api+json` (unless 204), or if the body does not validate against the schema for that status. It resolves `$ref` (including shared `components/responses`) and validates with opis.
  - `ApiError` (final readonly): `status`, `code`, `title`, `detail`, optional `pointer`, `parameter`, `meta`; `toArray()` in the contract's `Error` shape.
  - `InvalidDocument extends \RuntimeException`: carries `list<ApiError>` and the HTTP status; Task 3's readers throw it.
  - `ApiErrorRenderer::render(\Throwable $e, Request $request): ?JsonResponse` returning null for requests outside `/api`.
  - `JsonApiResponse::data(array $data, int $status = 200): JsonResponse`, `JsonApiResponse::noContent(): Response`.
  - Route names: `api.books.index`, `api.books.show`, `api.categories.index`, `api.depth-levels.index`.

- [ ] **Step 1: Write `ContractHelperTest` first and make the helper real before any endpoint.** Feed `Contract` hand-built `TestResponse`s for `showBook`: a correct book document passes; one missing `attributes.depth` fails; one with `isbn` as a number fails; `isbn: null` passes; status 418 fails as unlisted; a correct 404 error document passes; an error with a code outside the enum fails. This is the proof the helper bites.
- [ ] **Step 2: Write the endpoint tests** (Pest, `RefreshDatabase`, signed in with `actingAs(User::factory()->create())`, books made through the use cases from the container). `ReadBooksTest`: lists the shelf by default in title order; `filter[status]=wanted`; each of `filter[category]`, `filter[depth]`, `filter[author]`, `filter[text]`; two filters combine; a blank filter is ignored; an unknown category id gives an empty list; `filter[depth]=7`, `filter[status]=lent`, and `filter[category]=nope` each give 422 with `source.parameter`; shows one book with its categories; 404 for an unknown id and for `/api/books/not-a-uuid`. `ReadCategoriesAndDepthTest`: categories in name order; six depth levels with the enum's labels and descriptions. `ApiErrorsTest`: a dataset of all ten method-and-path pairs, each without a session, gives 401 with code `unauthenticated` and no redirect; an unknown path under `/api` gives a 404 error document; with `app.debug` set to true and a use case swapped in the container for one that throws `new \RuntimeException('secret /home/forge path')`, the answer is a 500 error document whose JSON contains neither `secret`, `RuntimeException`, `trace`, nor `file`; a `TokenMismatchException` rendered for an `/api` request gives 401. Every test calls `Contract::assertResponseMatches` (the 500 case excepted if the contract lists none; say so in the test).
- [ ] **Step 3: Run** `php artisan test --compact tests/Feature/Api`. Expected: the helper test passes after Step 1; the rest FAIL (no routes).
- [ ] **Step 4: Implement** the routes for all ten operations' paths that this task owns (the four reads), the renderer, the resources, and the controllers. The 401 dataset covers write routes that do not exist until Task 3: register those six routes now pointing at controller methods that Task 3 fills in, each throwing a `\LogicException('Built in Task 3')`, so the auth test is true from this commit. Use `search-docs` for how Laravel 13 registers extra route files inside the web group and renders exceptions.
- [ ] **Step 5: Run** `composer ci:check`. Expected: PASS.
- [ ] **Step 6: Commit** `feat(api): the read endpoints, the error renderer, and contract tests`.

### Task 3: The write endpoints

**Files:**
- Create: `app/Http/Api/ReadsNewBook.php`, `app/Http/Api/ReadsBookChange.php`, `app/Http/Api/ReadsCategory.php`, `tests/Feature/Api/WriteBooksTest.php`, `tests/Feature/Api/WriteCategoriesTest.php`
- Modify: `app/Http/Controllers/Api/BookController.php` (`store`, `update`, `destroy`), `app/Http/Controllers/Api/CategoryController.php` (`store`, `update`, `destroy`), `app/Http/Api/ApiErrorRenderer.php` (the 409 cases and the category pointer)

**Interfaces:**
- Consumes: Task 1's `AddBook` result, `ChangeBook`, `BookChanges`, `CategoryNotFound::categoryId()`; Task 2's `ApiError`, `InvalidDocument`, `JsonApiResponse`, `Contract`.
- Produces: each reader has one public method taking the request (and the id from the address where there is one) and returning domain values, or throwing `InvalidDocument` with every error found. `ReadsBookChange` returns `BookChanges` plus the ordered list of category ids as sent, so the renderer can turn a `CategoryNotFound` into `/data/relationships/categories/data/N`.

- [ ] **Step 1: Write the tests** (each asserts against the contract). `WriteBooksTest`: adds a book with only a title (201, a `Location` header if the contract names one, on the shelf); adds with every member; adds to the wishlist; ISBN-10 with hyphens in, 13 digits out; a wanted book added again for the shelf gives 200 and the same id; a repeat gives 409 `book_already_in_catalog` with `meta.existingBookId`; a blank title and a bad ISBN together give 422 with two errors, pointers `/data/attributes/title` and `/data/attributes/isbn`; a missing title, a wrong `type`, an unknown attribute (`pages`), an unknown top-level member of `data`, a title of 501 characters, an `http` cover (stored as `https`), a body that is not JSON, each as its own test with the status and pointer the design's table gives. Changing: only the title; every part at once; `isbn: null` clears and an absent `isbn` keeps (same for `coverUrl`); `status` moves it; `depth` 5 and depth 7 (422); categories replaced as a whole; `categories.data: []` empties; a category that does not exist gives 404 with the pointer to its index **and the title sent alongside is unchanged in the database**; another book's ISBN gives 409 and nothing changes; `id` different from the address gives 409 `id_mismatch`; empty change gives 200; unknown book 404. Removing: 204 and gone; again 404. `WriteCategoriesTest`: add (201), the same name in another case (409 `category_name_taken`), blank and 101 characters (422); rename, rename to its own name in another case (200), rename to another's name (409), unknown (404), id mismatch (409); remove (204) and its books remain without it; remove again (404).
- [ ] **Step 2: Run** the two files. Expected: FAIL.
- [ ] **Step 3: Implement** the readers and controller methods. A reader checks the document's shape itself (object, `data`, `type`, `id`, allowed members) and builds each value object inside a try that turns `Bathys\Domain\InvalidValue` into an `ApiError` with the member's pointer, continuing to the next member.
- [ ] **Step 4: Run** `composer ci:check`. Expected: PASS.
- [ ] **Step 5: Commit** `feat(api): the write endpoints for books and categories`.

### Task 4: Docs and release (top-level session)

- [ ] Roadmap row 1e (part one done v0.11.0); `CHANGELOG.md` `[0.11.0]`; `package.json`; design status; `docs/development.md` or `docs/ai-tooling.md` if the contract-test method needs a pointer; `CLAUDE.md` commands unchanged unless a new one was run.
- [ ] Whole-branch review by `reviewer` and by `security-reviewer`; fixes landed.
- [ ] Release checklist from CLAUDE.md; confirm the live version reads 0.11.0, `/` still lists eight books, and `GET /api/books` without a session answers 401.
