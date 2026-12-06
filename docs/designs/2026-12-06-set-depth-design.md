# Design: say how deeply a book has been read, from its page

**Status:** Approved by Ryan on December 6, 2026. Built in v0.16.0 by [its plan](../plans/2026-12-06-set-depth.md).
**Roadmap item:** [Phase 1, step 1f](../roadmap.md#phase-1-catalog)
**Builds on:** [the book page design](2026-12-05-book-page-design.md), [the passkey sign-in design](2026-12-05-passkey-sign-in-design.md), [ADR-0008](../adr/0008-web-ui-shares-the-api-contract.md)

---

## Intent

Ryan, December 6, 2026: "I am hungry for the ability to declare an updated state of the book, to say that I've read it or partially read it." Every book already holds a depth, the one rating Bathys keeps ([spec, Depth](../spec.md)). The core can set it and the API can change it. No screen can.

## Goals

1. Signed in, Ryan sets a book's depth from its page with one tap.
2. A visitor sees each book's depth and cannot change it.
3. The shelf shows which books have been read, and how far.

## Non-goals

- A history of when a depth changed, or which part of a book was read (the spec says neither is tracked).
- Filtering or sorting the shelf by depth. A natural next step, not in this one.
- Other edits to a book. They come with the editing screens.

---

## Decisions

| # | Decision | Whose |
|---|---|---|
| 1 | **The six levels stay as the spec has them** (not yet read, two inspectional levels, two analytical levels, syntopical). Ryan confirmed on December 6, 2026. | Ryan |
| 2 | **The control is the list of all six levels on the book's page,** each with its name and one-line meaning, the current one marked. Signed in, each is a button; tapping one sets it at once, with no separate save. Any level can be chosen at any time, up or down (the spec: "set directly"). | Technical, from the spec |
| 3 | **A visitor sees only the current level,** as today. The full list is for the person who can use it. | Technical |
| 4 | **The page posts to a web route, `PUT /books/{id}/depth`,** which calls the `SetDepth` use case and redirects back to the book's page. This is the ordinary Inertia way to change something: the forgery check, the redirect, and the fresh props all come for free. The API's `PATCH /api/books/{id}` stays the way a program changes a book; both call the core, so the rule lives in one place. The props the page gets back still go through the resources (ADR-0008). | Technical |
| 5 | **The route requires sign-in and is rate limited.** A guest is sent to the sign-in page. A value that is not a whole number from 0 to 5 is refused with a validation error and changes nothing. A book that does not exist is a 404. | Technical |
| 6 | **The shelf shows a book's depth on its row** when it is above "not yet read": the level's name in small type. A book not yet read shows nothing, so the list stays quiet while most books are unread. | Technical |
| 7 | **The page receives all six levels** as a `depthLevels` prop through `DepthLevelResource`, the same shape `GET /api/depth-levels` returns. | Technical |

## Edge cases

- Setting the level a book already has: accepted, nothing changes, the page comes back the same.
- Two taps in quick succession: the last one wins. One user, no conflict to resolve.
- A session that expired while the page was open: the post is refused, and Inertia sends Ryan to sign in.

## Production

No migration. `books.depth` has existed since v0.10.0.
