# The API Contract (Step 1c) Implementation Plan

> **For agentic workers:** REQUIRED SUB-SKILL: Use superpowers:subagent-driven-development (recommended) or superpowers:executing-plans to implement this plan task-by-task. Steps use checkbox (`- [ ]`) syntax for tracking.

**Goal:** `contracts/openapi.yaml` describes every Phase 1 endpoint and shape, and the shelf page's props match the new book shape.

**Architecture:** The contract is written by hand first (ADR-0005). TypeScript types are generated from it. `BookResource`, the one class that serializes a book for both the web UI and the API (ADR-0008), is widened to the contract's full book shape.

**Tech Stack:** OpenAPI 3.1, `openapi-typescript`, Laravel `JsonResource`, Pest.

**Spec:** [`docs/designs/2026-12-05-api-contract-design.md`](../designs/2026-12-05-api-contract-design.md) and [`contracts/openapi.yaml`](https://github.com/polarispixels/bathys/blob/main/contracts/openapi.yaml).

## Global Constraints

- The contract wins over the code. If `BookResource` and the contract disagree, change `BookResource`.
- No endpoint, route, migration, or use case in this step.
- `BookResource` reads only from the domain `Book`; nothing in `core/` changes.
- No em dashes in comments or docs.
- Before each commit: `vendor/bin/pint --dirty --format agent`, then `composer ci:check` on its own (never piped). It fails if `resources/js/types/api.d.ts` is stale.

## Review Focus

1. Every use case from step 1b has an operation, and every operation names responses for each way it can fail.
2. Every domain limit appears in the contract with the same number (`Title::MAX_LENGTH`, `Author::MAX_LENGTH`, `CategoryName::MAX_LENGTH`, `CoverUrl::MAX_LENGTH`, depth 0 to 5). Pinned by a test in Task 2.
3. The shelf page's props carry every member the contract marks required on a book. Pinned by a test in Task 2.
4. A nullable member (`isbn`, `coverUrl`) is present and `null`, never missing.

---

### Task 1: The contract (top-level session)

**Files:** `contracts/openapi.yaml`, `resources/js/types/api.d.ts` (generated)

- [x] Write the paths, schemas, responses, and security scheme per the design.
- [x] `npm run contract:types`, then `npm run types:check`. Expected: both pass.
- [x] Commit `feat(contract): the Phase 1 endpoints and shapes`.

### Task 2: `BookResource` emits the full book shape, and the limits are pinned

**Files:**
- Modify: `app/Http/Resources/BookResource.php`
- Test: `tests/Feature/ShelfPageTest.php` (add one test), `tests/Architecture/ContractLimitsTest.php` (create)

**Interfaces (produces):** `BookResource::toArray()` returns

```php
[
    'type' => 'books',
    'id' => string,
    'attributes' => [
        'title' => string,
        'authors' => list<string>,
        'isbn' => ?string,        // Isbn::toString() or null
        'coverUrl' => ?string,    // CoverUrl::toString() or null
        'status' => string,
        'depth' => int,           // Depth->value
        'addedAt' => string,
    ],
    'relationships' => [
        'categories' => ['data' => list<array{type: 'categories', id: string}>],
    ],
]
```

- [x] **Step 1: Write the tests.**
  - In `ShelfPageTest.php`: `it('gives each book every member the contract requires')`. Add a book through `AddBook`, request `/`, and assert with Inertia's `AssertableInertia` that `books.data.0` has `attributes.isbn` (null), `attributes.coverUrl` (null), `attributes.depth` (0), and `relationships.categories.data` (an empty list), alongside the members it already checks.
  - `tests/Unit/BookResourceTest.php` (create): `it('serializes a book with an ISBN, a cover, a depth, and categories')`. Build a domain `Book` by hand with all four set (two categories), resolve `(new BookResource($book))->resolve()`, and assert the whole array with `toBe`, attributes in the order above.
  - `tests/Architecture/ContractLimitsTest.php`: `it('states the same limits in the contract as in the domain')`. Parse `contracts/openapi.yaml` with `Symfony\Component\Yaml\Yaml::parseFile` and assert `components.schemas.Title.maxLength` is `Title::MAX_LENGTH`, `Authors.items.maxLength` is `Author::MAX_LENGTH`, `CategoryAttributes.properties.name.maxLength` is `CategoryName::MAX_LENGTH`, `CoverUrl.maxLength` is `CoverUrl::MAX_LENGTH`, `DepthValue.enum` equals the `Depth` case values, and `BookStatus.enum` equals the `Status` case values. If `symfony/yaml` is not installed (`composer show symfony/yaml`), stop and report instead of adding a dependency.
- [x] **Step 2: Run** the three files. Expected: the two resource tests FAIL (members missing); the limits test PASSES already (the contract was written with the right numbers). To prove the limits test bites, change `Title.maxLength` in the contract to 501, see it fail, and change it back.
- [x] **Step 3: Implement** the wider `toArray()` with a matching array-shape PHPDoc.
- [x] **Step 4: Run** `composer ci:check`. Expected: PASS.
- [x] **Step 5: Commit** `feat(api): the book resource carries the contract's full book shape`, body `Closes #22`.

### Task 3: Docs and release (top-level session)

- [x] Roadmap row 1c to `done v0.9.0`; `CHANGELOG.md` `[0.9.0]`; `package.json` to `0.9.0`; design status; spec "Next Step"; `docs/ai-tooling.md` linter open item.
- [x] Whole-branch review by `reviewer`; fixes landed.
- [x] Release checklist from CLAUDE.md; confirm the live version reads 0.9.0 and `/` still lists eight books.
