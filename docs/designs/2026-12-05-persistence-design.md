# Design: persistence for the catalog (Phase 1, step 1d)

**Status:** Built in v0.10.0 (December 5, 2026) by [its plan](../plans/2026-12-05-persistence.md), and frozen.
**Roadmap item:** [Phase 1, step 1d](../roadmap.md#phase-1-catalog)
**Builds on:** [the application layer design](2026-12-05-application-layer-design.md) (the ports to implement), [the shelf slice design](2026-11-07-shelf-slice-design.md) (the first table, record, mapper, and repository), [ADR-0004](../adr/0004-pragmatic-persistence.md) (Eloquent behind repository interfaces)

---

## Intent

The core can already hold a book's ISBN, cover, depth, and categories, and manage a list of categories. Postgres cannot keep any of that yet. This step gives each of them a place in the database and teaches the persistence adapter to carry them, so every use case from step 1b works against the real database exactly as it does against the in-memory double.

## Goals

1. A book saved with an ISBN, a cover, a depth, and categories comes back from Postgres with all four. The shared repository suite proves it against both storages.
2. Categories are stored. `CategoryRepository` has an Eloquent implementation, bound in the composition root, passing the shared category suite.
3. The eight books already in production are untouched: the migration only adds columns and tables.
4. The rules that span storage hold on Postgres: adding a wanted book again for the shelf moves it (spec decision 23), and removing a category takes it off its books.

## Non-goals

- Endpoints and sign-in (step 1e). Screens (1f).
- Query methods on the ports. Lists are still filtered in the use case ([application layer design, decision 2](2026-12-05-application-layer-design.md)).
- Changing or re-seeding the books already stored.

---

## Decisions (December 5, 2026)

All technical: recommendations recorded here. Tables follow the domain model, never the reverse (ADR-0004).

| # | Decision |
|---|---|
| 1 | **Three additions to the schema, in one migration that only adds.** `books` gains `isbn` (13 characters, nullable), `cover_url` (text, nullable), and `depth` (small integer, default 0). A new `categories` table holds `id` (UUID) and `name`. A new `book_category` table joins them. Existing rows get no ISBN, no cover, and depth 0, which is what they have in the domain. |
| 2 | **One ISBN, one book, enforced twice.** `AddBook` and `EditBook` check first and give the friendly error. A unique index on `books.isbn` is the backstop: Postgres lets many rows have no ISBN and refuses a second row with the same one. |
| 3 | **Category name uniqueness stays in the use case only.** The rule ignores case using Unicode case folding in PHP, which Postgres's `lower()` does not match exactly, and with one user there is no race to guard. A database index can be added later if a second writer ever appears. |
| 4 | **The join table cascades.** A row in `book_category` is deleted when its book or its category is deleted. So `RemoveBook` needs no cleanup, and a category can never be left attached to a book after it is gone. |
| 5 | **Removing a category needs no transaction port.** `RemoveCategory` takes the category off each book, then deletes it; if it stops halfway, running it again finishes the job, and the cascade in decision 4 guarantees the end state. A `Transaction` port would add a concept to the core for a failure that repairs itself. |
| 6 | **Saving a book is one database transaction:** the row and its category links are written together or not at all. |
| 7 | **Category order on a book is not stored.** The contract says the order carries no meaning. Books come back from Postgres with their categories in id order (UUID v7, so the order the categories were created). The shared suite compares category ids as a set. |
| 8 | **`BookRecord` gets a `categories` relationship** (`belongsToMany` to a new `CategoryRecord`), always eager-loaded by the repository, so listing the catalog is two queries however many books there are. |
| 9 | **Records stay inside the persistence adapter.** The architecture rule that confines `BookRecord` is widened to `CategoryRecord`, and seen to fail once with a planted use. |

## The schema

```
books           + isbn       varchar(13)  null, unique
                + cover_url  text      null
                + depth      smallint  not null default 0, check 0 to 5

categories        id         uuid      primary key
                  name       text      not null
                  created_at, updated_at (with time zone)

book_category     book_id      uuid  references books(id)      on delete cascade
                  category_id  uuid  references categories(id) on delete cascade
                  primary key (book_id, category_id)
                  index (category_id)
```

`down()` drops the two tables and the three columns. Rolling back loses what they held, as any rollback of an additive migration does.

## The adapter

| Class | Change |
|---|---|
| `BookRecord` | New columns fillable; `depth` cast to integer; `categories()` relationship. |
| `BookMapper` | `toDomain` builds `Isbn`, `CoverUrl`, `Depth`, and `CategoryId`s from the record; `fill` writes the three columns. Category links are written by the repository, because a relationship can only be synced after the row exists. |
| `EloquentBookRepository` | `save` wraps the row and `categories()->sync(...)` in a transaction; `find` and `all` eager-load `categories`. |
| `CategoryRecord`, `CategoryMapper`, `EloquentCategoryRepository` | New, mirroring the book trio. |
| `CoreServiceProvider` | Binds `CategoryRepository` to the Eloquent implementation. |

## Tests

- **`BookRepositoryContract` (shared):** a book with an ISBN, a cover, and a depth round-trips; clearing the ISBN and cover round-trips; a book in two categories round-trips (ids compared as a set); taking a book out of a category and saving removes the link; `all()` returns each book with its own categories. The trait gains one hook, `ensureCategoryExists(CategoryId $id)`, because Postgres refuses a link to a category that is not stored: the in-memory test does nothing, the Eloquent test saves a category.
- **`CategoryRepositoryContract` (shared):** now also runs against Postgres.
- **Adapters, Postgres only:** deleting a category removes its links (the cascade); deleting a book removes its links; a second book with the same ISBN is refused by the database; saving twenty books and calling `all()` runs two queries.
- **Feature, through the container:** `AddBook` twice with the same ISBN (wanted, then shelf) leaves one row on the shelf; `RemoveCategory` leaves the books and no links.
- **Architecture:** `CategoryRecord` is used only in the persistence adapter, factories, and seeders.

## Edge cases

- The frozen seed migration runs before this one on a fresh database and inserts rows without the new columns; the defaults fill them. `migrate:fresh` in CI proves it on every run.
- A stored value the domain now refuses (for example a 979-0 ISBN written before decision 24) would make `toDomain` throw. Nothing has been stored yet, so there is none.
- `depth` outside 0 to 5 cannot be written through the domain, and a check constraint refuses it in the database too (added in review), so one hand-edited row cannot break the whole shelf.

## Production

Merging this step runs the migration on the production database (`migrate --force` on deploy). It adds three columns and two tables and changes no existing value. Database backups are not on yet ([#6](https://github.com/polarispixels/bathys/issues/6)); the eight seeded books can be recreated from the seed migration, so nothing irreplaceable is at risk today, but backups must be on before Ryan's real catalog goes in.

## Out of scope

- A database index for category names (decision 3).
- Preventing lazy loading app-wide, query analysis tooling.
- Atomic multi-part book changes for `PATCH` (the `ChangeBook` use case, step 1e, [#37](https://github.com/polarispixels/bathys/issues/37)).
