# Design: the application layer (Phase 1, step 1b)

**Status:** Built in v0.8.0 (December 5, 2026) by [its plan](../plans/2026-12-05-application-layer.md), and frozen.
**Roadmap item:** [Phase 1, step 1b](../roadmap.md#phase-1-catalog)
**Spec:** [The Book](../spec.md#the-book), [Depth](../spec.md#depth), [Adding Books](../spec.md#adding-books)
**Builds on:** [the domain core design](2026-11-07-domain-core-design.md) (the rules), [the shelf slice design](2026-11-07-shelf-slice-design.md) (the first ports and use cases), [ADR-0003](../adr/0003-hexagonal-architecture.md), [ADR-0004](../adr/0004-pragmatic-persistence.md)

---

## Intent

Step 1a wrote down what a book and a category are. This step writes down what Ryan can *do* with them: one small class per action (a use case), each talking to storage only through a port. When it ships, every catalog action exists and is tested without a database, a web page, or an API. Steps 1c to 1f then give those actions a contract, a table, endpoints, and screens.

## Goals

1. Every action in the roadmap's 1b row is a use case in `core/Application/` with tests in `tests/Core/Application/`.
2. The rules that need the whole catalog (a category name is used once; removing a category takes it off its books) live in use cases, enforced once.
3. The in-memory doubles behave like real storage: a change that is never saved is not stored ([#23](https://github.com/polarispixels/bathys/issues/23)).
4. The live site keeps working. The shelf page is the only caller today and shows the same eight books.

## Non-goals

- Saving the fields step 1a added (ISBN, cover, categories, depth) to Postgres. That is step 1d. See [What the database cannot keep yet](#what-the-database-cannot-keep-yet).
- Endpoints, request validation, and JSON (steps 1c and 1e). Screens (1f). Looking books up by title or barcode (1g).
- Paging. A personal catalog is hundreds of books; lists return everything.

## Anti-goals

- Use cases that take arrays of strings and validate them. They take domain values (`Title`, `Isbn`, `Depth`); turning a typed string into a value, and a bad one into an error message, is the adapter's job.
- Filtering written twice, once in PHP for the double and once in SQL. Lists are filtered and sorted in the use case, so every storage gives the same answer.

---

## Decisions (December 5, 2026)

| # | Decision | Whose |
|---|---|---|
| 1 | **Adding a book that is already in the catalog** (same ISBN): **a wanted book becomes owned; any other repeat is refused.** If the matching book is on the wishlist and the new one is for the shelf, the wishlist entry moves to the shelf and no second entry is made. It keeps its own details, as any move does. Every other repeat (shelf onto shelf, wanted onto wanted, wanted when already owned) is refused, naming the book already there. Books without an ISBN are never compared. Editing a book to carry another book's ISBN is refused the same way. | Ryan |
| 2 | **Lists are filtered and sorted in the use case, not the repository.** The repository hands over every book; `ListBooks` narrows and orders them. One implementation serves the double and Postgres, at the cost of loading the whole catalog, which is fine at this size. If the catalog ever grows past a few thousand books, the port gains a query method. | Claude |
| 3 | **One `ListBooks` use case replaces `ListShelf`.** It takes a status (shelf or wishlist) and an optional filter. The shelf page calls it with `Status::OnShelf`. | Claude |
| 4 | **Both lists are in title order,** ignoring case, as the shelf is today. Other orders can come with the screens in 1f if Ryan wants them. | Claude |
| 5 | **A filter has four optional parts, combined with "and":** a category, a depth, an author (the exact name, for "everything by this author"), and free text (found anywhere in the title or in any author's name, ignoring case). | Claude |
| 6 | **Editing replaces the descriptive fields together:** title, authors, ISBN, cover. One use case, `EditBook`, not four. An adapter that receives a partial change loads the book and fills in the rest. | Claude |
| 7 | **A missing book or category is an error with its own class** (`BookNotFound`, `CategoryNotFound`), as is a category name already in use (`CategoryNameTaken`). Adapters turn them into 404 and 409 responses later. Removing a book or category that is already gone is also `NotFound`, so a stale screen hears about it. | Claude |
| 8 | **Renaming a category may change only its capitalization.** "fiction" to "Fiction" is allowed; the name check ignores the category being renamed. | Claude |
| 9 | **The in-memory doubles copy on save and on read** (#23), and the shared repository suite gains "an unsaved change is not stored". | Claude |
| 10 | **Removing a category is not atomic in the core.** The use case takes the category off each book, then deletes it. Step 1d decides how Postgres makes that all-or-nothing (a transaction around the use case, or a cascading pivot). | Claude |

---

## Ports

`core/Ports/`, each an interface with a class comment saying what the core needs and why.

**`BookRepository`** (widened)

| Method | Meaning |
|---|---|
| `save(Book $book): void` | Store, replacing any book with the same id. (Exists.) |
| `find(BookId $id): ?Book` | The book, or `null`. |
| `remove(BookId $id): void` | Delete. Removing an absent id does nothing (the use case decides whether that is an error). |
| `all(): list<Book>` | Every book, both statuses. Order not specified. |

`onShelf()` is removed; `ListBooks` filters `all()`.

**`CategoryRepository`** (new): `save(Category)`, `find(CategoryId): ?Category`, `remove(CategoryId): void`, `all(): list<Category>`, with the same meanings.

**`IdGenerator`** gains `nextCategoryId(): CategoryId`. **`Clock`** is unchanged.

### Doubles and shared suites

- `tests/Doubles/InMemoryBookRepository` and a new `InMemoryCategoryRepository` store a `clone` on `save` and return clones from `find` and `all`. A shallow clone is a true copy here: everything a `Book` or `Category` holds is an immutable value, a list of them, or a `DateTimeImmutable`.
- `tests/Shared/BookRepositoryContract` gains: find returns a saved book; find returns `null` for an unknown id; remove deletes; removing an unknown id is harmless; `all` returns both statuses; an unsaved change is not stored. The existing tests move from `onShelf()` to `all()`.
- `tests/Shared/CategoryRepositoryContract` (new) covers the same six behaviors for categories. Only the in-memory double runs it in this step.
- `EloquentBookRepository` implements `find`, `remove`, and `all` on the existing table, so the shared suite keeps running against Postgres. `UuidV7IdGenerator` implements `nextCategoryId()`.

## Use cases

`core/Application/`, one `final` class each, one public `execute()` method, dependencies through the constructor.

| Use case | `execute(...)` | Rules |
|---|---|---|
| `AddBook` (widened) | `(Title $title, array $authors = [], Status $status = Status::OnShelf, ?Isbn $isbn = null, ?CoverUrl $coverUrl = null): Book` | New id and the current time from the ports. Depth starts at 0, no categories. If `$isbn` matches a book already in the catalog: when that book is wanted and `$status` is `OnShelf`, move it to the shelf, save it, and return it; otherwise throw `BookAlreadyInCatalog`. |
| `EditBook` | `(BookId $id, Title $title, array $authors, ?Isbn $isbn, ?CoverUrl $coverUrl): Book` | Replaces the four descriptive fields. Status, depth, categories, and `addedAt` are untouched. An ISBN that another book holds throws `BookAlreadyInCatalog`; the book's own ISBN is fine. |
| `RemoveBook` | `(BookId $id): void` | |
| `MoveBook` | `(BookId $id, Status $to): Book` | Calls `moveToShelf()` or `moveToWishlist()`. Moving to the current status succeeds and changes nothing. |
| `SetDepth` | `(BookId $id, Depth $depth): Book` | Any level, any time. |
| `CategorizeBook` | `(BookId $bookId, CategoryId $categoryId): Book` | The category must exist. Adding one the book already has changes nothing. |
| `UncategorizeBook` | `(BookId $bookId, CategoryId $categoryId): Book` | The category need not exist (it may just have been removed). Removing one the book is not in changes nothing. |
| `AddCategory` | `(CategoryName $name): Category` | The name must not match an existing category (`CategoryName::equals`, so case and spacing are ignored). |
| `RenameCategory` | `(CategoryId $id, CategoryName $name): Category` | Same check, ignoring the category itself. |
| `RemoveCategory` | `(CategoryId $id): void` | Takes the category off every book that has it, saves those books, then deletes the category. No book is removed. |
| `ListCategories` | `(): list<Category>` | Name order, ignoring case. |
| `ListBooks` | `(Status $status, ?BookFilter $filter = null): list<Book>` | Title order ignoring case, then id, exactly as `ListShelf` sorted. |

Every use case that takes a `BookId` throws `BookNotFound` when there is no such book; likewise `CategoryNotFound`. Each exception is a small `final` class in `core/Application/` extending `\RuntimeException`, with a named constructor and a plain-words message (`BookNotFound::withId(BookId $id)`, `CategoryNotFound::withId(CategoryId $id)`, `CategoryNameTaken::named(CategoryName $name)`, `BookAlreadyInCatalog::holding(Isbn $isbn, Book $existing)` with an `existing(): Book` reader so an adapter can point at the book already there).

**`BookFilter`** is a `final readonly` class in `core/Application/` with a constructor of four optional named parts, `?CategoryId $category`, `?Depth $depth`, `?Author $author`, `?string $text`, and one method, `matches(Book $book): bool`. Text is cleaned with `Text::normalize()`; blank text means no text filter. Matching ignores case with `mb_strtolower` on both sides.

## What the database cannot keep yet

The `books` table has no columns for ISBN, cover, depth, or categories until step 1d, and `BookMapper` does not carry them. Until then a use case that sets one of those against Postgres would lose the value silently. Nothing can reach that path: the only callers of use cases in the running app are the shelf page (`ListBooks`) and the seeder (`AddBook` with a title and authors). The shared repository suite therefore tests only what both storages keep today, and step 1d adds the round-trip tests for the new fields to the shared suite when it adds the columns. Step 1d must land before step 1e exposes any of these use cases.

## Changes outside `core/`

Small, and only what the wider ports force:

- `EloquentBookRepository`: `find`, `remove`, `all`; `onShelf` removed.
- `UuidV7IdGenerator`: `nextCategoryId()`.
- `ShelfController` and `ShelfSeeder`: call `ListBooks` with `Status::OnShelf`; the seeder passes authors as a list.
- Tests that called `ListShelf` or the old `AddBook` signature follow.

## Edge cases the tests must cover

- Add, repeats: a wanted book added again for the shelf with the same ISBN (typed as ISBN-10 the second time) moves to the shelf, keeps its id, title, depth, and categories, and the catalog still holds one book; shelf onto shelf, wanted onto wanted, and wanted onto shelf each throw `BookAlreadyInCatalog` and store nothing; two books with no ISBN and the same title are both kept.
- Add: only a title gives a shelf book at depth 0; a wanted book with authors, ISBN, and cover keeps them all; the id and time come from the ports.
- Edit: giving a book the ISBN another book holds throws `BookAlreadyInCatalog`; saving a book with its own ISBN unchanged succeeds; clearing the ISBN and cover with `null`; an unknown id throws `BookNotFound`; depth and categories survive an edit.
- Move: wanted to shelf and back keeps everything else; an unknown id throws.
- Categorize: an unknown category throws `CategoryNotFound` and the book is unchanged in storage; twice is once.
- Add category: "fiction" when "Fiction" exists throws `CategoryNameTaken`; so does " Fiction ".
- Rename: to another category's name throws; to its own name in a different case succeeds.
- Remove category: two books in it and one not; afterwards neither has it, the third is untouched, all three still exist, and the category is gone. An unknown id throws.
- List: the wishlist does not show shelf books; a category filter; a depth filter; an author filter that is exact ("Gino Wickman" does not match "Gino Wickman Jr."); text "great" finds "Good to Great" and text "collins" finds it by author; two filters together narrow further; an empty result is an empty list; blank text is no filter.
- Doubles: load a book, change it, do not save, load again: unchanged.

## Out of scope

- Persistence of the new fields, the `categories` table, and atomic category removal (1d).
- The contract and endpoints (1c, 1e), including how a partial edit arrives.
- Sort options other than title, and paging.
- A standalone "does the catalog already hold this ISBN" lookup for the barcode flow (1g). `AddBook` does its own check.

## Left to the builder

- Exception message text.
- Whether the use cases share a small private "load or throw" helper or repeat the three lines.

## Changes to other documents

- `docs/spec.md`: Decisions Log rows 23 (repeats) and 24 (printed-music numbers are not ISBNs, [#34](https://github.com/polarispixels/bathys/issues/34), fixed in this step's branch).
- `CHANGELOG.md`, `docs/roadmap.md`: on release.
