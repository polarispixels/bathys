# Persistence for the Catalog (Step 1d) Implementation Plan

> **For agentic workers:** REQUIRED SUB-SKILL: Use superpowers:subagent-driven-development (recommended) or superpowers:executing-plans to implement this plan task-by-task. Steps use checkbox (`- [ ]`) syntax for tracking.

**Goal:** Postgres keeps a book's ISBN, cover, depth, and categories, and the list of categories, so every use case works against the real database.

**Architecture:** Eloquent records behind the core's repository ports (ADR-0004). A mapper translates between each domain object and its record. One shared test suite per port runs against both the in-memory double and Postgres.

**Tech Stack:** Laravel 13, Eloquent, Postgres 18, Pest and PHPUnit.

**Spec:** [`docs/designs/2026-12-05-persistence-design.md`](../designs/2026-12-05-persistence-design.md). Its Decisions, schema, adapter table, and Tests sections fix what to build.

## Global Constraints

- Nothing in `core/` changes, and nothing in `core/` imports the framework. Never weaken an architecture test.
- Migrations only add: new tables, new nullable or defaulted columns. Do not edit `2026_11_07_000000_create_books_table.php` or `2026_11_07_000001_seed_the_first_shelf.php`, and do not touch existing rows.
- Records carry a `Record` suffix and are used only inside `App\Adapters\Persistence`, factories, and seeders.
- Shared contract traits (`tests/Shared/`) use PHPUnit assertions only and must pass against both storages.
- Use `search-docs` (Laravel Boost) before relying on an Eloquent or schema API you are not sure of in Laravel 13.
- No em dashes in comments or docs.
- Before each commit: `vendor/bin/pint --dirty --format agent`, then `composer ci:check` on its own (never piped). Local Postgres must be up (`docker compose up -d`).

## Review Focus

1. The eight seeded books survive: after `migrate` on a database that already holds them, each has no ISBN, no cover, depth 0, and no categories. `migrate:fresh` (frozen seed migration first, then the new migration) works. Pinned in Task 2.
2. Taking a book out of a category and saving really deletes the link (a `sync`, not an `attach`). Pinned in Task 2's shared test.
3. Listing the catalog does not run one query per book. Pinned in Task 2.
4. A half-written save cannot happen: if writing the links fails, the row change is rolled back. Pinned in Task 2.
5. Two books cannot share an ISBN even if the use case check is bypassed. Pinned in Task 2.

---

### Task 1: Categories in Postgres

**Files:**
- Create: `database/migrations/2026_12_05_000000_create_categories_table.php`, `app/Models/CategoryRecord.php`, `app/Adapters/Persistence/CategoryMapper.php`, `app/Adapters/Persistence/EloquentCategoryRepository.php`, `tests/Adapters/Persistence/EloquentCategoryRepositoryTest.php`
- Modify: `app/Providers/CoreServiceProvider.php`, `tests/Architecture/CoreDependencyTest.php`

**Interfaces (produces):**
- Table `categories`: `id` uuid primary key, `name` text, timestamps.
- `CategoryRecord` (table `categories`, string key, not incrementing, fillable `id`, `name`), mirroring `BookRecord`.
- `CategoryMapper::toDomain(CategoryRecord $record): Category`, `CategoryMapper::fill(CategoryRecord $record, Category $category): CategoryRecord`.
- `EloquentCategoryRepository implements Bathys\Ports\CategoryRepository`, bound in `CoreServiceProvider`.

- [x] **Step 1: Write the tests.** `EloquentCategoryRepositoryTest` mirrors `EloquentBookRepositoryTest`: `use CategoryRepositoryContract; use RefreshDatabase;`, `makeRepository()` returns `app(CategoryRepository::class)`. In `CoreDependencyTest.php`, widen the record rule to cover both records: `expect(['App\Models\BookRecord', 'App\Models\CategoryRecord'])` with the same allowed namespaces, and add `'App\Models\CategoryRecord'` to the controllers rule.
- [x] **Step 2: Run** `php artisan test --compact --testsuite=Adapters`. Expected: FAIL (no binding, no table).
- [x] **Step 3: Implement** the migration, record, mapper, repository, and binding. `remove` uses `whereKey($id)->delete()`.
- [x] **Step 4: Prove the architecture rule bites.** Temporarily add `use App\Models\CategoryRecord;` and a reference to it in `app/Http/Controllers/Web/ShelfController.php`, run `php artisan test --compact --testsuite=Architecture`, see it fail, remove the lines, see it pass. Report the failing output line.
- [x] **Step 5: Run** `composer ci:check`. Expected: PASS.
- [x] **Step 6: Commit** `feat(persistence): categories in Postgres`.

### Task 2: A book's ISBN, cover, depth, and categories in Postgres

**Files:**
- Create: `database/migrations/2026_12_05_000001_add_isbn_cover_depth_and_categories_to_books.php`, `tests/Feature/CatalogOnPostgresTest.php`
- Modify: `app/Models/BookRecord.php`, `app/Adapters/Persistence/BookMapper.php`, `app/Adapters/Persistence/EloquentBookRepository.php`, `tests/Shared/BookRepositoryContract.php`, `tests/Core/Ports/InMemoryBookRepositoryTest.php`, `tests/Adapters/Persistence/EloquentBookRepositoryTest.php`

**Interfaces:**
- Consumes: Task 1's `categories` table and `CategoryRecord`.
- Produces:
  - `books.isbn` `char(13)` nullable with a unique index, `books.cover_url` text nullable, `books.depth` small integer default 0; table `book_category` (`book_id`, `category_id`, both foreign keys with `cascadeOnDelete`, composite primary key).
  - `BookRecord::categories(): BelongsToMany` to `CategoryRecord` through `book_category`.
  - In `BookRepositoryContract`: `abstract protected function ensureCategoryExists(CategoryId $id): void;` (in-memory test: empty body; Eloquent test: save a `CategoryRecord` with that id and any name).

- [x] **Step 1: Add the shared tests** to `BookRepositoryContract`: `test_isbn_cover_and_depth_survive_a_save` (ISBN `9780306406157`, cover `https://covers.openlibrary.org/b/id/1-L.jpg`, depth `ReadAnalytically`, read back with `find`); `test_clearing_the_isbn_and_cover_survives_a_save`; `test_a_books_categories_survive_a_save` (two categories; compare sorted id strings); `test_taking_a_book_out_of_a_category_survives_a_save` (save in two, `uncategorize` one, save, `find`: one left); `test_all_returns_each_book_with_its_own_categories` (book A in category 1, book B in category 2, book C in none).
- [x] **Step 2: Add the Postgres-only tests** to `EloquentBookRepositoryTest`: `test_deleting_a_category_removes_its_links_but_not_the_book`; `test_removing_a_book_removes_its_links`; `test_the_database_refuses_a_second_book_with_the_same_isbn` (two different ids, same ISBN, saved straight through the repository: expect `Illuminate\Database\UniqueConstraintViolationException`); `test_listing_does_not_query_per_book` (save 20 books each in a category, `DB::enableQueryLog()`, call `all()`, assert the log holds at most 2 queries); `test_a_failed_save_changes_nothing` (save a book titled `Before`; retitle it `After` and categorize it into a category id that is not stored, so the link insert violates the foreign key; expect an `Illuminate\Database\QueryException`; a fresh `find` still shows `Before`. Run the failing save inside `DB::transaction` savepoint-safe code as the repository does; if `RefreshDatabase`'s outer transaction makes the assertion impossible after the error, report that instead of weakening the test).
- [x] **Step 3: Write `tests/Feature/CatalogOnPostgresTest.php`** (Pest, through the container, in the style of `tests/Feature/ShelfSeederTest.php`): `it('moves a wanted book to the shelf when it is added again, on the real database')` (`AddBook` wanted with ISBN `9780306406157`, then `AddBook` for the shelf with `0-306-40615-2`: one row with that ISBN, status `shelf`); `it('refuses a repeat on the real database')` (`BookAlreadyInCatalog`); `it('removes a category and keeps its books, on the real database')` (`AddCategory`, two `AddBook`, `CategorizeBook` both, `RemoveCategory`: both books remain, `book_category` is empty, `ListCategories` is empty); `it('keeps a depth set on a book, on the real database')` (`SetDepth`, then `ListBooks`); `it('leaves the seeded books as they were')` (each of the eight seeded books has a null ISBN, a null cover, depth 0, and no categories).
- [x] **Step 4: Run** `php artisan test --compact --testsuite=Adapters` and the new Feature file. Expected: FAIL (columns missing).
- [x] **Step 5: Implement.** The migration; `BookRecord` (fillable, `depth` cast `integer`, the relationship); `BookMapper::toDomain` builds the full `Book` using the record's loaded `categories` (ids only), `fill` writes `isbn`, `cover_url`, `depth`; `EloquentBookRepository::save` wraps `fill(...)->save()` and `categories()->sync($ids)` in `DB::transaction`; `find` and `all` use `with('categories')`.
- [x] **Step 6: Run** `composer ci:check`. Expected: PASS. Then run `php artisan migrate:fresh --env=testing` once on its own and confirm it exits 0 (the frozen seed migration followed by the new ones).
- [x] **Step 7: Commit** `feat(persistence): a book's ISBN, cover, depth, and categories in Postgres`.

### Task 3: Docs and release (top-level session)

- [x] Roadmap row 1d to `done v0.10.0`; `CHANGELOG.md` `[0.10.0]`; `package.json` to `0.10.0`; design status; spec "Next Step" and the data model sketch if it differs; `core/README.md` unchanged.
- [x] Read both migrations line by line (the top-level session reviews migrations), then a whole-branch review by `reviewer`; fixes landed.
- [x] Ask Ryan before merging: the merge runs the migration on production. (Approved December 5, 2026.)
- [ ] Release checklist from CLAUDE.md; confirm the live version reads 0.10.0 and `/` still lists eight books.
