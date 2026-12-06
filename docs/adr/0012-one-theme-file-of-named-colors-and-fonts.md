# ADR-0012: One Theme File of Named Colors and Fonts

- **Status:** Accepted
- **Date:** December 5, 2026
- **Decided by:** Ryan Grissinger, delegating to Claude's recommendation
- **Related:** [ADR-0002](0002-put-portability-where-change-is-likely.md), [ADR-0006](0006-react-with-typescript-through-inertia.md), [visual style design](../designs/2026-12-05-visual-style-design.md)

## Context

Bathys picked a preliminary visual style and palette on December 5, 2026 (Contemporary Editorial Design with Ink, Paper, and Signal). Ryan wants to be able to change both later. The look of an app is exactly the kind of thing that changes, which is where [ADR-0002](0002-put-portability-where-change-is-likely.md) says portability belongs.

The starter kit already defines its colors as CSS variables in `resources/css/app.css`, exposed to Tailwind under role names (`background`, `foreground`, `primary`, `muted-foreground`, and so on), and its components use those names. Nothing yet stops a page from writing a raw color instead.

## Decision

1. **`resources/css/app.css` is the theme.** Every color, typeface, and corner radius is defined there once, under a role name, and nowhere else.
2. **Pages and components use role names only** (`bg-background`, `text-primary`, `font-serif`), never a raw color value such as `#0057B8` or `oklch(...)` or a Tailwind palette color such as `text-blue-700`.
3. **A test enforces it.** It scans `resources/js/` (except generated code and the vendored `components/ui/` primitives) and fails on a hex color literal or a CSS color function (`oklch()`, `rgb()`, `hsl()`) outside comments. Like any architecture rule, it was planted with a violation once and seen to fail.

## Reasoning and alternatives considered

- **Tailwind palette classes in components (`text-slate-900`).** Quick, but a palette change touches every file.
- **A separate design-token pipeline (Style Dictionary, a JSON token file compiled to CSS).** Worth it when several apps or platforms share tokens. Bathys has one stylesheet; CSS variables already are the tokens.
- **A theme switcher with several palettes.** Not needed until there is a second palette. The role names make it possible later without changing components.

## Consequences

- **A palette swap edits one file.** A style swap edits that file plus the few components whose layout the style shapes.
- **Role names must describe jobs, not colors.** `primary` means "the color of things you can act on," not "blue." The visual style design keeps the role-to-color table.
- **Derived tints are mixed in the theme file** (`color-mix` of Ink and Paper), never picked by hand, so they move with the palette.
- **The guard covers TypeScript and TSX only.** Tailwind palette classes (`text-red-500`) and Blade views are not scanned. The starter kit's components still contain `dark:` variants and a few palette classes; they are replaced as step 1f rebuilds each screen.
