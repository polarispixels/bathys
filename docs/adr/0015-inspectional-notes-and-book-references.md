# ADR-0015: Inspectional Notes Get Their Own Field, and Book References Resolve When the Page Is Shown

- **Status:** Accepted
- **Date:** December 13, 2026
- **Decided by:** Ryan Grissinger, delegating to Claude's recommendation (he approved the approach in conversation)
- **Related:** [inspectional notes design](../designs/2026-12-13-inspectional-notes-design.md), [spec decision 35](../spec.md#decisions-log), [ADR-0014](0014-enrichment-through-ports-after-the-response.md)

## Context

Ryan wants short inspectional notes on every book, written automatically, beside the long analytical notes that are written only on request (spec decision 35). The notes name other books, and Ryan wants those names to link to the books' pages when they are in the library, and to show as outside books when they are not.

## Decision

1. **A separate `inspectionalNotes` field,** not a section at the top of the reading notes.
2. **Claude answers enrichment with structured fields, and the adapter writes the Markdown.**
3. **Books are named with `[[Exact Title]]`,** and the renderer turns each one into a link or a "not in the library" tag every time the page is shown. Nothing about the link is stored.

## Reasoning

1. **Separate field.** Enrichment fills only empty fields (ADR-0014). If automatic notes and requested notes shared one field, enrichment could not tell "empty" from "Ryan's notes, no inspectional part yet", and a rewrite of one would risk the other.
2. **Structured answer.** The template is a product rule. Composing it in code guarantees the same sections in the same order on every book, puts library books first in Pairs with, and lets the adapter check each field (length, counts, no URLs) instead of parsing prose.
3. **References resolved at view time.** A link written into the notes would name a book id that can go stale, and a title written as plain text would stay plain after the book joins the library. Resolving on view keeps the stored text readable, survives removals, and turns a mention into a link the day the book is added. The cost is one catalog read per book page, which is small for a catalog of this size.

## Consequences

- API and MCP clients see `[[Title]]` in the raw Markdown; the contract describes the convention.
- A title written slightly differently from the catalog's (a subtitle, a different spelling) shows as "not in the library". Writers use the catalog's exact title; matching forgives only case, spacing, and quote style.
- Lists leave notes out: `search-books`, the REST book list, and the shelf page props omit both notes attributes, so a listing stays readable and the public shelf page does not carry every book's notes. A single book (`get-book`, the REST book, the book page) includes them.
