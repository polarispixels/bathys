# The Domain Core (Step 1a) Implementation Plan

> **For agentic workers:** REQUIRED SUB-SKILL: Use superpowers:subagent-driven-development (recommended) or superpowers:executing-plans to implement this plan task-by-task. Steps use checkbox (`- [ ]`) syntax for tracking.

**Goal:** Finish the domain core: `Isbn`, `CoverUrl`, `Depth`, `Category` with its id and name, the remaining `Book` state and methods, and length limits on typed text (#22).

**Architecture:** Plain PHP under `core/Domain/` (namespace `Bathys\Domain`), no framework. Value objects are `final readonly` classes with a private constructor, `fromString()`, `toString()`, and `equals()`; `Depth` is a native enum; entities are `final` classes with one named method per change. The shelf slice (v0.5.0) already delivered `Book`, `BookId`, `Title`, `Author`, `Status`, and `Text`; copy their shape and comment style.

**Tech Stack:** PHP 8.4, `ext-intl`, `ext-mbstring`, Pest.

**Spec:** [`docs/designs/2026-11-07-domain-core-design.md`](../designs/2026-11-07-domain-core-design.md), and the spec's [The Book](../spec.md#the-book) and [Depth](../spec.md#depth).

## Global Constraints

- Nothing in `core/` imports `Illuminate\`, `Laravel\`, `Inertia\`, or `App\`. Never weaken an architecture test.
- This step touches only `core/Domain/`, `tests/Core/Domain/`, and docs. No migration, no mapper change, no use case, no endpoint, no UI. `app/Adapters/Persistence/BookMapper.php` must keep compiling unchanged, so new `Book` constructor parameters go last and have defaults.
- Every rejected value throws a subclass of `Bathys\Domain\InvalidValue`, built by a named static constructor, with a plain-words message (it will reach the API and the UI later).
- Each class opens with one short paragraph saying what the concept is and why it is a class and not a string. Tests are sentences in the user's words; test files mirror the class layout.
- Regular expressions on input are anchored with `\A` and `\z` (a `$` also matches before a trailing newline).
- No em dashes in comments, messages, or docs.
- Write the tests each task lists and no more. Run `php artisan test --compact --testsuite=Core`, then `composer test`, before each commit.

## Review Focus

1. An ISBN pasted from a web page with typographic hyphens (`978‑0‑306‑40615‑7`, U+2011) or a non-breaking space is accepted. Pinned in Task 1.
2. A cover URL carrying a username or password, or with no host (`https:///x.jpg`), is rejected. Pinned in Task 1.
3. A book rebuilt through the constructor with a repeated category id holds it once. Pinned in Task 3.
4. After the first of two categories is removed, `categoryIds()` is still a list starting at index 0. Pinned in Task 3.
5. A length limit counts characters, not bytes: 500 "é" is a valid title. Pinned in Task 4.

---

### Task 1: `Isbn` and `CoverUrl`

**Files:**
- Create: `core/Domain/Book/Isbn.php`, `core/Domain/Book/InvalidIsbn.php`, `core/Domain/Book/CoverUrl.php`, `core/Domain/Book/InvalidCoverUrl.php`
- Test: `tests/Core/Domain/Book/IsbnTest.php`, `tests/Core/Domain/Book/CoverUrlTest.php`

**Interfaces (produces):**
- `Isbn::fromString(string $isbn): self`, `toString(): string` (always 13 digits), `equals(Isbn $other): bool`
- `InvalidIsbn::notAnIsbn(string $given): self`
- `CoverUrl::fromString(string $url): self`, `toString(): string`, `equals(CoverUrl $other): bool`
- `InvalidCoverUrl::notAnHttpsUrl(string $given): self`

- [ ] **Step 1: Write `IsbnTest.php`.** Use Pest datasets where several inputs share one assertion.
  - `it('turns an ISBN-10 into its 13-digit form')`: `0-306-40615-2` gives `9780306406157`, and equals `Isbn::fromString('9780306406157')`.
  - `it('accepts an ISBN-10 with an X check digit, in either case')`: `0-8044-2957-X` and `080442957x` both give `9780804429573`.
  - `it('accepts hyphens, spaces, and the dashes a web page uses')`: `978 0 306 40615 7`, `978-0-306-40615-7`, `"978\u{2011}0\u{2011}306\u{2011}40615\u{2011}7"`, `"978\u{00A0}0306406157"` all give `9780306406157`.
  - `it('keeps a 979 ISBN-13 as given')`: `979-10-90636-07-1` gives `9791090636071`.
  - `it('rejects a 13-digit barcode that is not a book')`: `4006381333931` throws `InvalidIsbn`.
  - `it('rejects anything that is not an ISBN')` with dataset: `9780306406158` (wrong check), `0306406153` (wrong ISBN-10 check), `978030640615` (12), `03064061521` (11), `03064X6152` (X not last), `97803064O6157` (letter), `''`, `"9780306406157\n"` is **accepted** (whitespace is stripped), so do not list it; list `'ISBN 9780306406157'`. Each throws `InvalidIsbn`.
- [ ] **Step 2: Run** `php artisan test --compact tests/Core/Domain/Book/IsbnTest.php`. Expected: FAIL, class `Isbn` not found.
- [ ] **Step 3: Implement.** Strip with `preg_replace('/[\s\p{Pd}]+/u', '', $isbn)`; if that returns `null` (invalid UTF-8) throw `InvalidIsbn`. Then match `/\A\d{9}[\dXx]\z/` (ISBN-10: weights 10 down to 1, sum divisible by 11, `X` is 10; convert to `978` + first 9 digits + recomputed mod-10 check) or `/\A97[89]\d{10}\z/` (ISBN-13: weights 1,3 alternating, sum divisible by 10). Anything else throws. Message: `"{given}" is not a valid ISBN. An ISBN has 10 or 13 digits, and the last one is a check digit.`
- [ ] **Step 4: Write `CoverUrlTest.php`.**
  - `it('accepts an https address')`: `https://covers.openlibrary.org/b/id/1-L.jpg` round-trips unchanged.
  - `it('upgrades http to https')`: `http://covers.openlibrary.org/b/id/1-L.jpg` gives `https://covers.openlibrary.org/b/id/1-L.jpg`.
  - `it('trims surrounding space')`: `"  https://covers.openlibrary.org/b/id/1-L.jpg\n"` gives the clean address.
  - `it('accepts an uppercase scheme')`: `HTTPS://covers.openlibrary.org/x.jpg` gives `https://covers.openlibrary.org/x.jpg`.
  - `it('rejects anything that is not a web address for an image host')` with dataset: `ftp://covers.openlibrary.org/x.jpg`, `covers.openlibrary.org/x.jpg`, `javascript:alert(1)`, `https:///x.jpg`, `https://user:secret@covers.openlibrary.org/x.jpg`, `"https://covers.openlibrary.org/a b.jpg"`, `"https://covers.openlibrary.org/x\u{0007}.jpg"`, `''`, and an address longer than 2,000 characters. Each throws `InvalidCoverUrl`.
  - `it('compares by address')`: the http and https forms of one address are equal.
- [ ] **Step 5: Run** the file. Expected: FAIL, class not found.
- [ ] **Step 6: Implement.** Trim Unicode whitespace; reject if empty, longer than 2,000 characters, or matching `/[\s\p{Cc}]/u`; `parse_url`; require scheme `http` or `https` (case-insensitive), a non-empty `host`, and no `user` or `pass`; store `'https'` + the rest of the address after the original scheme. Message: `"{given}" is not a usable cover address. A cover must be an https web address.`
- [ ] **Step 7: Run** `php artisan test --compact --testsuite=Core`, then `composer test`. Expected: PASS.
- [ ] **Step 8: Commit** `feat(core): Isbn and CoverUrl value objects`.

### Task 2: `Depth` and `Category`

**Files:**
- Create: `core/Domain/Book/Depth.php`, `core/Domain/Category/Category.php`, `core/Domain/Category/CategoryId.php`, `core/Domain/Category/CategoryName.php`, `core/Domain/Category/InvalidCategoryName.php`
- Test: `tests/Core/Domain/Book/DepthTest.php`, `tests/Core/Domain/Category/CategoryIdTest.php`, `tests/Core/Domain/Category/CategoryNameTest.php`, `tests/Core/Domain/Category/CategoryTest.php`

**Interfaces (produces):**
- `enum Depth: int` with `label(): string` and `description(): string`
- `CategoryId::fromString(string $id): self`, `toString()`, `equals(CategoryId $other)`; throws `Bathys\Domain\InvalidId::notAUuid()` (existing)
- `CategoryName::fromString(string $name): self`, `toString()`, `equals(CategoryName $other)`; `InvalidCategoryName::blank(): self`
- `new Category(CategoryId $id, CategoryName $name)`, `id()`, `name()`, `rename(CategoryName $name): void`, `isNamed(CategoryName $name): bool`

`Depth` cases, values, labels, and descriptions (exact text, from the spec):

| Case | Value | `label()` | `description()` |
|---|---|---|---|
| `NotYetRead` | 0 | Not yet read | Known to the catalog, not yet touched |
| `Skimmed` | 1 | Inspected: skim | Adler's systematic skim: title, preface, contents, index, a few key chapters, the last pages |
| `ReadSuperficially` | 2 | Inspected: superficial read | Read straight through without stopping on hard parts |
| `ReadPartAnalytically` | 3 | Analytical (partial) | Careful reading of part of the book |
| `ReadAnalytically` | 4 | Analytical (complete) | Careful reading of the whole book |
| `ReadSyntopically` | 5 | Syntopical | Compared with other books on a shared question |

- [ ] **Step 1: Write the tests.**
  - `DepthTest`: `it('has six levels, 0 to 5')` (`array_map(fn ($d) => $d->value, Depth::cases())` is `[0,1,2,3,4,5]`); `it('names each level in the spec\'s words')` (a dataset of all six labels); `it('describes each level')` (`Depth::Skimmed->description()` equals the table text, and no case has an empty description); `it('has no level 7')` (`Depth::from(7)` throws `ValueError`, `Depth::tryFrom(7)` is `null`).
  - `CategoryIdTest`: the same three cases as `BookIdTest.php` (lowercases an uppercase UUID; rejects a 35-character string, a non-hex string, and an empty string with `InvalidId`; equality).
  - `CategoryNameTest`: `it('cleans up spacing')` (`'  Science   Fiction '` gives `'Science Fiction'`); `it('rejects a blank name')` (`''`, `'   '`, `"\u{00A0}"` throw `InvalidCategoryName`); `it('matches ignoring case but keeps the typed case')` (`fiction` equals `Fiction`, and `toString()` is still `fiction`); `it('matches accented names ignoring case')` (`Économie` equals `économie`, and a decomposed `"E\u{0301}conomie"` equals both); `it('tells different names apart')`.
  - `CategoryTest`: `it('is named, and answers to its name in any case')` (`isNamed(CategoryName::fromString('FICTION'))` is true for a category named `Fiction`); `it('can be renamed and keeps its id')`.
- [ ] **Step 2: Run** `php artisan test --compact tests/Core/Domain/Category tests/Core/Domain/Book/DepthTest.php`. Expected: FAIL, classes not found.
- [ ] **Step 3: Implement.** `CategoryId` mirrors `BookId` exactly. `CategoryName` normalizes with `Text::normalize()`; `equals()` compares `mb_convert_case($value, MB_CASE_FOLD, 'UTF-8')` of both sides. `Depth` uses `match ($this)` for both methods, with a comment that `from(7)` throws PHP's own `ValueError` on purpose and adapters use `tryFrom()`.
- [ ] **Step 4: Run** the Core suite, then `composer test`. Expected: PASS.
- [ ] **Step 5: Commit** `feat(core): Depth levels and the Category entity`.

### Task 3: The rest of `Book`

**Files:**
- Modify: `core/Domain/Book/Book.php`
- Test: `tests/Core/Domain/Book/BookTest.php` (add to it; keep the existing tests and helpers)

**Interfaces:**
- Consumes: `Isbn`, `CoverUrl` (Task 1); `Depth`, `CategoryId` (Task 2).
- Produces:
  - Constructor: `(BookId $id, Title $title, array $authors, Status $status, \DateTimeImmutable $addedAt, ?Isbn $isbn = null, ?CoverUrl $coverUrl = null, array $categoryIds = [], Depth $depth = Depth::NotYetRead)`. `$categoryIds` is `list<CategoryId>`, repeats dropped, order kept. `Book::add()` keeps its current signature.
  - Changes (all `: void`): `retitle(Title $title)`, `assignIsbn(?Isbn $isbn)`, `changeCover(?CoverUrl $coverUrl)`, `moveToShelf()`, `moveToWishlist()`, `categorize(CategoryId $id)`, `uncategorize(CategoryId $id)`, `setDepth(Depth $depth)`.
  - Readers: `isbn(): ?Isbn`, `coverUrl(): ?CoverUrl`, `categoryIds(): list<CategoryId>`, `depth(): Depth`, `hasIsbn(): bool`, `isIn(CategoryId $id): bool`.

- [ ] **Step 1: Add the tests.**
  - `it('starts unread, with no ISBN, cover, or categories')`: `Book::add(...)` gives `depth()` `Depth::NotYetRead`, `isbn()` null, `hasIsbn()` false, `coverUrl()` null, `categoryIds()` `[]`.
  - `it('can be retitled')`.
  - `it('takes and gives up an ISBN and a cover')`: assign both, read them back, `hasIsbn()` true; assign `null` to each, both read `null`.
  - `it('keeps everything else when a wanted book moves to the shelf')`: a wanted book with authors, ISBN, cover, one category, and depth 3; after `moveToShelf()` the status is `OnShelf` and title, authors, ISBN, cover, categories, depth, and `addedAt` are unchanged.
  - `it('moves in either direction, and moving to where it already is changes nothing')`.
  - `it('takes any depth at any time')`: set 4, then 1, then 0, then 5.
  - `it('lets a wanted book hold a depth')`.
  - `it('holds a category once however often it is added')`: `categorize` twice, one entry, `isIn()` true.
  - `it('ignores removing a category it is not in')`.
  - `it('keeps categories as a plain list after one is removed')`: categorize A then B, uncategorize A, `categoryIds()` has exactly index `0`, holding B (`array_keys(...)` is `[0]`).
  - `it('drops repeated categories given to the constructor too')`: build with `[$a, $a, $b]` through the constructor, get two.
- [ ] **Step 2: Run** `php artisan test --compact tests/Core/Domain/Book/BookTest.php`. Expected: FAIL, undefined methods.
- [ ] **Step 3: Implement** with targeted edits to `Book.php`. Give each change method a one-line doc comment stating its rule; `setDepth` says it is named "set" because the spec says depth is set directly, with no history behind it.
- [ ] **Step 4: Run** the Core suite, then `composer test` (this also proves `BookMapper` still compiles and the Feature suite still passes). Expected: PASS.
- [ ] **Step 5: Commit** `feat(core): a book's ISBN, cover, categories, depth, and moves`.

### Task 4: Length limits and a clear message for unreadable text (#22)

**Files:**
- Modify: `core/Domain/Text.php`, `core/Domain/InvalidText.php`, `core/Domain/Book/Title.php`, `core/Domain/Book/InvalidTitle.php`, `core/Domain/Book/Author.php`, `core/Domain/Book/InvalidAuthor.php`, `core/Domain/Category/CategoryName.php`, `core/Domain/Category/InvalidCategoryName.php`
- Test: `tests/Core/Domain/Book/TitleTest.php`, `tests/Core/Domain/Book/AuthorTest.php`, `tests/Core/Domain/Category/CategoryNameTest.php`

**Interfaces (produces):**
- Public constants `Title::MAX_LENGTH = 500`, `Author::MAX_LENGTH = 200`, `CategoryName::MAX_LENGTH = 100` (step 1c mirrors them as `maxLength` in the contract).
- `InvalidTitle::tooLong(int $max): self`, `InvalidAuthor::tooLong(int $max): self`, `InvalidCategoryName::tooLong(int $max): self`; `InvalidText::notUtf8(): self`.

- [ ] **Step 1: Add the tests.**
  - `TitleTest`: `it('accepts a title of 500 characters, counting characters not bytes')` (`str_repeat('é', 500)` is valid); `it('rejects a title of 501 characters')` (throws `InvalidTitle`, message contains `500`); `it('says so when text is not valid UTF-8')` (`Title::fromString("Dune\xFF")` throws `InvalidText` whose message is not the blank message).
  - `AuthorTest`: 200 accepted, 201 throws `InvalidAuthor`.
  - `CategoryNameTest`: 100 accepted, 101 throws `InvalidCategoryName`.
- [ ] **Step 2: Run** the three files. Expected: FAIL (the 501-character title is accepted; the invalid bytes report "cannot be blank").
- [ ] **Step 3: Implement.** `Text::normalize()` starts with `if (! mb_check_encoding($text, 'UTF-8')) { throw InvalidText::notUtf8(); }`. Each value object checks `mb_strlen($normalized, 'UTF-8') > self::MAX_LENGTH` after the blank check. Messages: `A title cannot be longer than 500 characters.` (same pattern for an author name and a category name, built from `$max`); `Text must be valid UTF-8.`
- [ ] **Step 4: Run** the Core suite, then `composer test`. Expected: PASS.
- [ ] **Step 5: Commit** `feat(core): length limits on titles and names, and a clear error for invalid UTF-8`, with `Refs #22` in the body (the contract half of #22 lands in step 1c).

### Task 5: Docs and release (top-level session)

- [ ] `core/README.md`: one line naming `Book` as the worked example of an entity and `Isbn` as the worked example of a value object.
- [ ] Design doc: status to "Built in v0.7.0"; add decision 9 (length limits 500, 200, 100; cover address 2,000) and decision 10 (new `Book` constructor parameters are optional until persistence widens in 1d).
- [ ] Roadmap row 1a to `done v0.7.0`; `CHANGELOG.md` `[0.7.0]`; `package.json` to `0.7.0`.
- [ ] Whole-branch review by `reviewer`; fixes landed.
- [ ] Release checklist from CLAUDE.md; confirm the live version reads 0.7.0.
