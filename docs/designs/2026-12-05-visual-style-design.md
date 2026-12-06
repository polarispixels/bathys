# Design: the first visual style

**Status:** Approved by Ryan, December 5, 2026. Frozen once its plan ships.
**Roadmap item:** [Phase 1](../roadmap.md#phase-1-catalog), ahead of step 1f (the web UI)
**Builds on:** [ADR-0012](../adr/0012-one-theme-file-of-named-colors-and-fonts.md), [the shelf slice](2026-11-07-shelf-slice-design.md)
**Source:** the [Polaris Pixels Visual Design Laboratory](https://polarispixels.com/laboratory), read through its export ([`styles.json`](https://polarispixels.com/laboratory/styles.json), [`palettes.json`](https://polarispixels.com/laboratory/palettes.json))

---

## Intent

Bathys still wears the starter kit's grays. Give it a preliminary visual identity, chosen from the Laboratory, so later screens (step 1f) are designed in one style instead of each inventing its own. The choice is a starting point, not a final brand: it must be cheap to change.

## Goals

1. The shelf page reads as a page made for reading: serif titles, generous space, hairline rules.
2. Every color and typeface lives in one theme file under a role name. Changing the palette means editing that file only.
3. Every text color pairing used meets WCAG AA (4.5:1 for text, 3:1 for control edges).

## Non-goals

- Bento layouts and Letterpress touches (see Secondary styles). There is no screen for them yet.
- A dark theme.
- Restyling the documentation site at `/docs` beyond what it inherits from the shared stylesheet.
- A logo or wordmark redesign.

## Anti-goals

- A page component with a raw color value. That is how a palette swap becomes a hunt through every file.
- Decoration that makes the shelf slower to scan on a phone.

---

## Decisions (December 5, 2026)

| # | Decision | Whose |
|---|---|---|
| 1 | **Primary style: Contemporary Editorial Design** (Laboratory style 05: "literary, sophisticated, typographic"). | Ryan |
| 2 | **Palette: Ink, Paper, and Signal,** the Laboratory's reference palette, which the Laboratory itself pairs with this style. | Ryan, on Claude's recommendation |
| 3 | **Bento Design is a secondary layout,** used where content is a set of separate things to compare at a glance, such as a category index or an overview of depth reached. Bento tiles are drawn in the primary style: square corners and hairline rules, not Bento's default 20px rounded tiles. | Ryan proposed Bento; Claude proposed the drawing rule |
| 4 | **Letterpress Revival may appear only in small doses** on single moments, such as a book's own title page or an empty shelf. Not used for lists or forms. | Claude's proposal, not yet used |
| 5 | **Light only for now.** The app stops following the phone's dark mode until a dark palette is chosen and contrast-checked. The starter kit's Appearance settings page and its plumbing are removed, so nothing can switch it back on. | Ryan; removal is Claude's (technical) |
| 6 | **Typefaces:** Newsreader (one serif family with optical sizes) for headings and reading text; Instrument Sans for labels, captions, and small print. | Claude (technical) |
| 7 | **One theme file of named colors and fonts,** guarded by a test. See [ADR-0012](../adr/0012-one-theme-file-of-named-colors-and-fonts.md). | Claude (technical) |

## Approaches considered

Ryan's shortlist, compared using the Laboratory export:

- **Contemporary Editorial Design (chosen).** "Typography and pacing serve the reader." High-contrast serif headings, a text serif for reading, a plain sans for labels, generous margins, rules instead of boxes. Its own guidance warns against dense dashboards, bright multicolor palettes, and icon-heavy navigation, none of which Bathys needs.
- **Japanese Minimalism (runner-up).** Calm and spacious with one accent; pairs with the One Hue, Many Tones palette, whose darkening blues echo the name. Lost because its light sans-serif body text is less bookish, and its own notes warn that pale grays drift below contrast minimums.
- **Quiet Luxury.** The Laboratory's comparison: editorial "is built to be read," Quiet Luxury "is built to be felt." Its very generous space costs too much on a phone.
- **Letterpress Revival.** Wood-type headlines, tight density, centered stacked lines. Suits single moments, not lists or forms (decision 4).
- **Futurism.** Diagonal, compressed, fast. The opposite mood of a tool about slow, deep reading.

Palette runner-up: **Open Sea** (photographic, fits the name). Not used as is: its Deep Sky blue as link text on Horizon Cream is 4.43:1, just under 4.5:1, and its Cloud Mauve border on Horizon Cream is 2.83:1, under 3:1. A good candidate for a first palette swap, after adjusting those two colors.

## The palette, by role

| Role (theme name) | Color | Hex | Checked contrast |
|---|---|---|---|
| `background`, `card`, `popover` | Paper | `#FFFFFF` | |
| `foreground` and every `*-foreground` on Paper | Ink | `#111827` | 17.7:1 on Paper |
| `muted-foreground` (supporting text, placeholders) | Soft ink: 70% Ink mixed into Paper | about `#585D68` | 6.6:1 on Paper. Changed after review: with plain Ink, a placeholder looked like typed text. |
| `border`, `input`, `ring` | Ink | `#111827` | 17.7:1 (border as hairline) |
| `primary` (links, main action, selected item) | Signal Blue | `#0057B8` | 6.9:1 on Paper |
| `primary-foreground` | Paper | `#FFFFFF` | 6.9:1 on Signal Blue |
| `secondary`, `muted`, `accent` (hover, selected, quiet surfaces) | Ink wash: 6% Ink mixed into Paper | about `#F1F1F2` | Ink on it: 15.7:1. Changed after review: with plain Paper, hover and selected states vanished. The wash against Paper is only 1.13:1, so it is never the only sign of keyboard focus (#28). |
| `destructive` | unchanged from the starter kit | | Not part of the palette. Signal Blue must never mean "error" (the palette's own limit). |

Both tints are mixed from Ink and Paper in the theme file (`color-mix`), so they follow a palette change. The Laboratory notes that a gray is effectively a third color that needs its own check; these two were checked.

Hairline borders in full Ink can feel heavy; the builder may draw rules at a lighter weight (1px) but not in a lighter color, because a lighter gray would need its own contrast check for control edges.

## Type and shape

- **Headings:** Newsreader at a display size, weight 500 or 600, tight tracking. The page title is far larger than anything else on the page.
- **Reading text and book titles:** Newsreader, weight 400 to 500.
- **Labels, captions, authors under a title, the version line:** Instrument Sans, small.
- **Corners:** square at every size (`--radius: 0rem`, and every `--radius-*` points at it).
- **Calls to action:** editorial cues (a ruled link with an arrow) by default. A primary action used with the thumb (for example "scan a barcode", later) may be a real button.

## Left to the builder

- Exact type sizes and spacing on the shelf page, within the rules above.
- Whether the docs site picks up the new fonts from the shared stylesheet, and if so, that it still reads well. A full docs restyle is out of scope.
