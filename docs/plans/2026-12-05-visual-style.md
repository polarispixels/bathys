# The First Visual Style Implementation Plan

> **For agentic workers:** REQUIRED SUB-SKILL: Use superpowers:subagent-driven-development (recommended) or superpowers:executing-plans to implement this plan task-by-task. Steps use checkbox (`- [ ]`) syntax for tracking.

**Goal:** Give Bathys its first visual style (Contemporary Editorial with Ink, Paper, and Signal), light only, with every color and font defined once in the theme file.

**Architecture:** `resources/css/app.css` holds the role-named CSS variables Tailwind already reads; this plan changes their values, adds a serif font, removes dark mode, enforces "no raw colors in pages" with an architecture test, and restyles the one live page.

**Tech Stack:** Tailwind v4 (`@theme`), `laravel-vite-plugin/fonts` (Bunny), Inertia React, Pest.

**Spec:** [`docs/designs/2026-12-05-visual-style-design.md`](../designs/2026-12-05-visual-style-design.md), [ADR-0012](../adr/0012-one-theme-file-of-named-colors-and-fonts.md)

## Global Constraints

- Paper `#FFFFFF`, Ink `#111827`, Signal Blue `#0057B8`. No other palette colors; `destructive` keeps the starter value.
- Fonts: Newsreader (headings and reading text), Instrument Sans (labels, captions, small print).
- `--radius: 0`.
- Light only: no `dark` class from the system setting or the `appearance` cookie.
- No hex literal in `resources/js/` outside `components/ui/`, `types/api.d.ts`, `actions/`, `routes/`, `wayfinder/`.
- No em dashes in copy or docs.

## Review Focus

1. A phone in dark mode, or an old `appearance=dark` cookie, still gets the light page. Pinned by the cookie test in Task 2.
2. Fonts fail to load (offline, Bunny down): text falls back to a system serif or sans, never to a blank. Pinned by fallback stacks in Task 2 (checked by reading `app.css`).
3. A long title or many authors on a narrow phone wraps without overflowing. Checked by eye in Task 3 with a long seeded title.
4. Signal Blue used as body text on a quiet surface: allowed, because quiet surfaces are Paper (6.9:1).
5. The docs site still reads well with the shared stylesheet. Checked by eye in Task 3.

---

### Task 1: The raw-color guard

**Files:**
- Create: `tests/Architecture/ThemeColorsTest.php`
- Modify: `resources/js/app.tsx` (progress bar color)

- [ ] **Step 1: Write the test** `it('keeps raw hex colors out of pages and components')`: recursively scan `resources/js/**/*.{ts,tsx}` except the excluded paths above; collect `path:line` for every match of `/#[0-9a-fA-F]{3}(?:[0-9a-fA-F]{3})?(?:[0-9a-fA-F]{2})?\b/` inside a string or class name; `expect($violations)->toBe([])`.
- [ ] **Step 2: Run it:** `php artisan test --compact tests/Architecture/ThemeColorsTest.php`. Expected: FAIL naming `resources/js/app.tsx` (`#4B5563`). This is the planted violation, already in the code.
- [ ] **Step 3: Fix** the progress color to `'var(--color-primary)'`.
- [ ] **Step 4: Run again.** Expected: PASS.
- [ ] **Step 5: Commit** `test(architecture): keep raw colors out of pages and components (ADR-0012)`.

### Task 2: The theme, light only

**Files:**
- Modify: `resources/css/app.css`, `vite.config.ts`, `resources/views/app.blade.php`, `resources/js/app.tsx`
- Test: `tests/Feature/ShelfPageTest.php`

- [ ] **Step 1: Write the tests** in `ShelfPageTest.php`: `it('stays light when the appearance cookie asks for dark')`: `$this->withUnencryptedCookie('appearance', 'dark')->get('/')`; assert the `<html` tag has no `dark` class and the body has no `prefers-color-scheme` script.
- [ ] **Step 2: Run:** expect FAIL.
- [ ] **Step 3: Implement.**
  - `app.blade.php`: drop the `@class(['dark' => ...])`, the system dark-mode script, and the `html.dark` style; set `html { background-color: #FFFFFF; }` (Blade is not scanned; comment that it mirrors `--background`).
  - `app.tsx`: remove the `initializeTheme()` call and import.
  - `vite.config.ts`: add `bunny('Newsreader', { weights: [400, 500, 600], styles: ['normal', 'italic'] })`.
  - `app.css`: add `--font-serif: 'Newsreader', ui-serif, Georgia, serif;`; set the `:root` roles per the design's table (hex values); `--radius: 0`; delete the `.dark` block with a one-line comment pointing to the design's decision 5.
- [ ] **Step 4: Run** the test file. Expected: PASS.
- [ ] **Step 5: Commit** `feat(theme): Ink, Paper, and Signal with Newsreader, light only`.

### Task 3: The shelf page in the editorial style

**Files:**
- Modify: `resources/js/pages/shelf.tsx`

No new test: layout and type only; the existing `ShelfPageTest` still covers content.

- [ ] **Step 1:** Restyle per the design's "Type and shape": large Newsreader "Bathys" heading (far larger than the rest), the intro line in Newsreader, a hairline rule under the header, each book title in Newsreader, authors in small Instrument Sans with `text-muted-foreground`, hairline rules between books, the version line in small sans. Square logo corners. Role classes only.
- [ ] **Step 2:** `composer ci:check` passes; `npm run build` passes.
- [ ] **Step 3:** Look at `/` at phone width and `/docs` with `composer dev`; screenshot both into `.superpowers/`.
- [ ] **Step 4: Commit** `feat(web): the shelf page in the editorial style`.

### Task 4: Docs and release

- [ ] Add ADR-0012 to `docs/adr/README.md`; roadmap row "style" with `done v0.6.0`; `CHANGELOG.md` `[0.6.0]`; `package.json` to `0.6.0`; fix the roadmap's stale "#14" mention.
- [ ] Release checklist from CLAUDE.md, then confirm the live version reads 0.6.0.
