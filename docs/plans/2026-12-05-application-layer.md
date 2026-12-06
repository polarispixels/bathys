# The Application Layer (Step 1b) Implementation Plan

> **For agentic workers:** REQUIRED SUB-SKILL: Use superpowers:subagent-driven-development (recommended) or superpowers:executing-plans to implement this plan task-by-task. Steps use checkbox (`- [ ]`) syntax for tracking.

**Goal:** Every catalog action (add, edit, remove, move, categorize, set depth, manage categories, list and filter) exists as a use case in `core/Application/`, tested without a database.

**Architecture:** One `final` class per action with one `execute()` method, taking domain values and talking to storage through ports. Lists are filtered and sorted in the use case, so the in-memory double and Postgres give the same answer. The in-memory doubles copy on save and read so they behave like real storage.

**Tech Stack:** PHP 8.4, Pest (PHPUnit assertions inside the shared repository traits).

**Spec:** [`docs/designs/2026-12-05-application-layer-design.md`](../designs/2026-12-05-application-layer-design.md). Read its Decisions, Ports, Use cases, and Edge cases; every signature below comes from it.

## Global Constraints

- Nothing in `core/` imports `Illuminate\`, `Laravel\`, `Inertia\`, or `App\`. Controllers call use cases, never repositories. Never weaken an architecture test.
- Use cases take and return domain values (`Title`, `Isbn`, `Book`), never arrays of strings.
- No migration and no change to `BookMapper` or `BookRecord`: the new fields reach Postgres in step 1d. The shared `BookRepositoryContract` asserts only on id, title, authors, status, and `addedAt`.
- Every class opens with a short comment a learner can follow (what it is, why it is shaped this way). Copy the voice of `core/Application/AddBook.php` and `core/Ports/BookRepository.php`.
- Use case tests are Pest tests in `tests/Core/Application/<UseCase>Test.php`, named as sentences, built on `Tests\Doubles\InMemoryBookRepository`, `InMemoryCategoryRepository`, `SequentialIdGenerator`, and `FixedClock`.
- Exceptions: small `final` classes in `core/Application/` extending `\RuntimeException`, each with a named static constructor and a plain-words message.
- No em dashes in comments, messages, or docs.
- Before each commit: `vendor/bin/pint --dirty --format agent`, `php artisan test --compact --testsuite=Core`, then `composer test` on its own (never piped).

## Review Focus

1. A book wanted under an ISBN-13 and added for the shelf typed as its ISBN-10 is recognized as the same book. Pinned in Task 2.
2. A refused add or a refused categorize leaves storage exactly as it was. Pinned in Tasks 2 and 3.
3. A use case that changes a loaded book and forgets to save fails its test (the doubles copy). Pinned in Task 1, relied on everywhere.
4. Removing a category never removes a book, including a book whose only category it was. Pinned in Task 3.
5. Filter text with characters that mean something to a pattern (`.`, `%`, `(`) is matched literally, and case and accent form are ignored. Pinned in Task 4.

---

### Task 1: Wider ports, honest doubles, and one ISBN rule

**Files:**
- Modify: `core/Domain/Book/Isbn.php`, `tests/Core/Domain/Book/IsbnTest.php`
- Modify: `core/Ports/BookRepository.php`, `core/Ports/IdGenerator.php`, `tests/Doubles/InMemoryBookRepository.php`, `tests/Doubles/SequentialIdGenerator.php`, `tests/Shared/BookRepositoryContract.php`, `app/Adapters/Persistence/EloquentBookRepository.php`, `app/Adapters/Ids/UuidV7IdGenerator.php`, `tests/Adapters/Ids/UuidV7IdGeneratorTest.php`
- Create: `core/Ports/CategoryRepository.php`, `tests/Doubles/InMemoryCategoryRepository.php`, `tests/Shared/CategoryRepositoryContract.php`, `tests/Core/Ports/InMemoryCategoryRepositoryTest.php` (mirror `tests/Core/Ports/InMemoryBookRepositoryTest.php`)

**Interfaces (produces):**
- `BookRepository`: `save(Book $book): void`, `find(BookId $id): ?Book`, `remove(BookId $id): void` (absent id is harmless), `all(): list<Book>`, and `onShelf()` kept for now (Task 4 removes it).
- `CategoryRepository`: `save(Category $category): void`, `find(CategoryId $id): ?Category`, `remove(CategoryId $id): void`, `all(): list<Category>`.
- `IdGenerator::nextCategoryId(): CategoryId`. `SequentialIdGenerator` counts categories separately: `00000000-0000-7000-9000-%012d`.

- [x] **Step 1 (its own commit): printed-music numbers are not ISBNs.** Spec decision 24, #34. Add to `IsbnTest.php`: `it('refuses a printed-music number, which starts 979-0')` with `9790000000001` and `979-0-2600-0043-8` each throwing `InvalidIsbn`; confirm `979-10-90636-07-1` is still accepted by the existing test. See them fail, then reject any 13-digit number starting `9790` in `Isbn::fromString()` with a one-line comment. Commit `fix(core): refuse printed-music numbers (979-0) as ISBNs` with `Closes #34` in the body.
- [x] **Step 2: Extend `BookRepositoryContract`** with: `test_a_saved_book_can_be_found_by_its_id`, `test_an_unknown_id_finds_nothing` (`assertNull`), `test_a_removed_book_is_gone` (not found, and not in `all()`), `test_removing_an_unknown_id_is_harmless`, `test_all_returns_books_of_both_statuses`, `test_an_unsaved_change_is_not_stored` (save a book, `find` it, `retitle` the found copy and also `retitle` the original object, save neither, `find` again: the first title).
- [x] **Step 3: Write `CategoryRepositoryContract`** with the same six behaviors for `Category` (the unsaved change is a `rename`), plus `test_saving_the_same_id_again_replaces_it`.
- [x] **Step 4: Run** `php artisan test --compact --testsuite=Core` and `--testsuite=Adapters`. Expected: FAIL (methods and classes missing).
- [x] **Step 5: Implement.** The doubles store `clone $x` on save and return clones from `find`, `all`, and `onShelf`; say why in the class comment (a real database hands back a copy, so a forgotten save must not pass). `EloquentBookRepository`: `find` and `all` through the mapper, `remove` with `BookRecord::query()->whereKey($id)->delete()`. `UuidV7IdGenerator::nextCategoryId()` the same way as `nextBookId()`, with one test line.
- [x] **Step 6: Run** Core, then `composer test`. Expected: PASS.
- [x] **Step 7: Commit** `feat(core): find, remove, and all on the book port, a category port, and doubles that copy`, body `Closes #23`.

### Task 2: Book use cases

**Files:**
- Modify: `core/Application/AddBook.php`, `tests/Core/Application/AddBookTest.php`, `database/seeders/ShelfSeeder.php`, `tests/Feature/ShelfSeederTest.php` (only the call sites of the changed signature)
- Create: `core/Application/EditBook.php`, `RemoveBook.php`, `MoveBook.php`, `SetDepth.php`, `BookNotFound.php`, `BookAlreadyInCatalog.php`, and a test file for each use case

**Interfaces:**
- Consumes: Task 1's `find`, `remove`, `all`.
- Produces:
  - `AddBook::execute(Title $title, array $authors = [], Status $status = Status::OnShelf, ?Isbn $isbn = null, ?CoverUrl $coverUrl = null): Book` (`$authors` is `list<Author>`)
  - `EditBook::execute(BookId $id, Title $title, array $authors, ?Isbn $isbn, ?CoverUrl $coverUrl): Book`
  - `RemoveBook::execute(BookId $id): void`
  - `MoveBook::execute(BookId $id, Status $to): Book`
  - `SetDepth::execute(BookId $id, Depth $depth): Book`
  - `BookNotFound::withId(BookId $id): self`
  - `BookAlreadyInCatalog::holding(Isbn $isbn, Book $existing): self`, with `existing(): Book`

The repeat rule (spec decision 23), in `AddBook`: if `$isbn` is not null and a book in `all()` holds an equal ISBN, then when that book is wanted and `$status` is `OnShelf`, call `moveToShelf()` on it, save it, and return it (its own title, authors, cover, depth, categories, id, and `addedAt` are kept; the new details are dropped); in every other case throw `BookAlreadyInCatalog`. `EditBook` throws `BookAlreadyInCatalog` when `$isbn` is held by a different book.

- [x] **Step 1: Write the tests.** Every use case that takes an id gets `it('says so when there is no such book')` expecting `BookNotFound`. Then:
  - `AddBookTest` (keep the existing tests, adapted to the list signature): `it('adds a wanted book with its authors, ISBN, and cover')`; `it('starts every book unread and uncategorized')`; `it('moves a wanted book to the shelf when it is added again for the shelf')` (want `9780306406157`, set depth 2 and a category on it and save; add for the shelf with `Isbn::fromString('0-306-40615-2')` and a different title: the returned book has the original id and title, is on the shelf, depth 2, the category kept, and `all()` holds one book); `it('refuses a repeat of a book already on the shelf')`; `it('refuses wanting a book that is already wanted')`; `it('refuses wanting a book that is already owned')` (each: throws `BookAlreadyInCatalog`, `existing()` is the stored book, `all()` still holds one book); `it('keeps two hand-typed books with the same title and no ISBN')`.
  - `EditBookTest`: `it('replaces the title, authors, ISBN, and cover')`; `it('clears the ISBN and cover')`; `it('leaves status, depth, categories, and the added time alone')`; `it('refuses an ISBN another book holds')` (and the stored book is unchanged); `it('accepts its own ISBN unchanged')`.
  - `RemoveBookTest`: `it('removes the book')` (another book stays).
  - `MoveBookTest`: `it('moves a wanted book to the shelf and back, keeping everything else')`; `it('does nothing when the book is already there')`.
  - `SetDepthTest`: `it('sets any level at any time')` (4, then 1, each read back from the repository); `it('sets a depth on a wanted book')`.
- [x] **Step 2: Run** `php artisan test --compact tests/Core/Application`. Expected: FAIL.
- [x] **Step 3: Implement.** Each modifying use case: `find`, throw `BookNotFound` if null, call the domain method, `save`, return the book. Update the two `AddBook` call sites outside `core/` to pass authors as a list.
- [x] **Step 4: Run** Core, then `composer test`. Expected: PASS.
- [x] **Step 5: Commit** `feat(core): use cases to add, edit, remove, and move a book and set its depth`.

### Task 3: Category use cases

**Files:**
- Create in `core/Application/`: `AddCategory.php`, `RenameCategory.php`, `RemoveCategory.php`, `ListCategories.php`, `CategorizeBook.php`, `UncategorizeBook.php`, `CategoryNotFound.php`, `CategoryNameTaken.php`, and a test file for each use case

**Interfaces:**
- Consumes: `CategoryRepository`, `IdGenerator::nextCategoryId()` (Task 1); `BookNotFound` (Task 2).
- Produces:
  - `AddCategory::execute(CategoryName $name): Category`
  - `RenameCategory::execute(CategoryId $id, CategoryName $name): Category`
  - `RemoveCategory::execute(CategoryId $id): void` (constructor takes both repositories)
  - `ListCategories::execute(): list<Category>` (name order, `mb_strtolower`, then id)
  - `CategorizeBook::execute(BookId $bookId, CategoryId $categoryId): Book`
  - `UncategorizeBook::execute(BookId $bookId, CategoryId $categoryId): Book`
  - `CategoryNotFound::withId(CategoryId $id): self`, `CategoryNameTaken::named(CategoryName $name): self`

- [x] **Step 1: Write the tests.**
  - `AddCategoryTest`: `it('adds a category with the name as typed')`; `it('refuses a name already in use, whatever its case or spacing')` (dataset `fiction`, `FICTION`, `'  Fiction '` against an existing `Fiction`; throws `CategoryNameTaken`; `all()` still holds one).
  - `RenameCategoryTest`: `it('renames a category and keeps its id')`; `it('refuses another category\'s name')`; `it('may change only the capitalization of its own name')` (`fiction` to `Fiction`); `it('says so when there is no such category')`.
  - `RemoveCategoryTest`: `it('takes the category off its books and removes no book')` (books A and B in it, B also in a second category, C in neither; afterwards read all three back from the repository: none has it, B keeps its other category, all three exist, and the category is gone); `it('says so when there is no such category')`.
  - `ListCategoriesTest`: `it('lists categories by name, ignoring case')` (`history`, `Business`, `fiction` come back `Business`, `fiction`, `history`); `it('lists nothing when there are none')`.
  - `CategorizeBookTest`: `it('puts a book in a category')` (read back from the repository); `it('holds a category once however often it is added')`; `it('refuses a category that does not exist and leaves the book as it was')` (`CategoryNotFound`; the stored book has no categories); `it('says so when there is no such book')`.
  - `UncategorizeBookTest`: `it('takes a book out of a category')`; `it('does nothing when the book is not in it, even if the category is gone')`; `it('says so when there is no such book')`.
- [x] **Step 2: Run** `php artisan test --compact tests/Core/Application`. Expected: FAIL.
- [x] **Step 3: Implement.** Name checks use `Category::isNamed()` over `all()`; `RenameCategory` skips the category being renamed. `RemoveCategory`: find or throw, then for each book in `all()` that `isIn($id)`: `uncategorize`, `save`; then remove the category. Its class comment says the steps are not atomic in the core and that step 1d makes them so.
- [x] **Step 4: Run** Core, then `composer test`. Expected: PASS.
- [x] **Step 5: Commit** `feat(core): use cases to manage categories and categorize books`.

### Task 4: `ListBooks` and `BookFilter`, replacing `ListShelf`

**Files:**
- Create: `core/Application/ListBooks.php`, `core/Application/BookFilter.php`, `tests/Core/Application/ListBooksTest.php`, `tests/Core/Application/BookFilterTest.php`
- Delete: `core/Application/ListShelf.php`; move its tests from `tests/Core/Application/ListShelfTest.php` into `ListBooksTest.php` (same assertions, called with `Status::OnShelf`), then delete the old file
- Modify: `core/Ports/BookRepository.php` and both implementations (remove `onShelf`), `tests/Shared/BookRepositoryContract.php` (existing tests use `all()`; "a wanted book is not on the shelf" becomes part of `test_all_returns_books_of_both_statuses`), `app/Http/Controllers/Web/ShelfController.php`, `database/seeders/ShelfSeeder.php`, `tests/Feature/ShelfSeederTest.php`

**Interfaces (produces):**
- `ListBooks::execute(Status $status, ?BookFilter $filter = null): list<Book>`: books of that status that match, sorted as `ListShelf` sorted (title with `mb_strtolower`, then id).
- `new BookFilter(?CategoryId $category = null, ?Depth $depth = null, ?Author $author = null, ?string $text = null)` and `matches(Book $book): bool`. Parts combine with "and". `$text` goes through `Text::normalize()`; blank after that means no text filter. Text matches when `mb_strtolower` of the title, or of any author's name, contains `mb_strtolower` of the text (`str_contains`, no patterns).

- [x] **Step 1: Write the tests.**
  - `ListBooksTest`: the moved shelf tests; `it('lists the wishlist without the shelf')`; `it('narrows by a filter')` (one filtered call through the use case); `it('lists nothing when nothing matches')`.
  - `BookFilterTest`: `it('matches everything when empty')`; `it('matches by category')`; `it('matches by depth')`; `it('matches an author by exact name')` (`Gino Wickman` does not match a book by `Gino Wickman Jr.`); `it('finds text in the title, ignoring case')` (`great` finds `Good to Great`); `it('finds text in an author\'s name')` (`COLLINS`); `it('ignores accent form in text')` (text `"E\u{0301}conomie"` finds the title `Économie`); `it('treats pattern characters as plain text')` (`.` does not match `Dune`; `%` matches nothing; `(2nd` finds `Traction (2nd Edition)`); `it('treats blank text as no filter')` (`'   '`); `it('needs every part to match')` (right category, wrong depth: no match).
- [x] **Step 2: Run** the two files. Expected: FAIL.
- [x] **Step 3: Implement,** then remove `ListShelf` and `onShelf`, and point `ShelfController` and `ShelfSeeder` at `ListBooks` with `Status::OnShelf`.
- [x] **Step 4: Run** Core, then `composer test`, then `composer ci:check`. Expected: PASS, and `grep -rn "ListShelf\|onShelf" app core database tests routes` prints nothing.
- [x] **Step 5: Commit** `feat(core): list and filter the shelf and the wishlist`.

### Task 5: Docs and release (top-level session)

- [x] `core/README.md`: point at `AddBook` as the worked example of a use case and `BookRepository` as the worked example of a port.
- [x] Design status to "Built in v0.8.0"; roadmap row 1b to `done v0.8.0`; `CHANGELOG.md` `[0.8.0]`; `package.json` to `0.8.0`; spec "Next Step".
- [x] Whole-branch review by `reviewer`; fixes landed.
- [x] Release checklist from CLAUDE.md; confirm the live version reads 0.8.0 and `/` still lists eight books.
