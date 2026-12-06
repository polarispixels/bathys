# Design: passkey-only sign-in (Phase 1, step 1e, part two)

**Status:** Built in v0.15.0 (December 6, 2026) by [its plan](../plans/2026-12-05-passkey-sign-in.md), with the shelf kept public to read, and frozen.
**Roadmap item:** [Phase 1, step 1e](../roadmap.md#phase-1-catalog)
**Builds on:** [the endpoints design](2026-12-05-api-endpoints-design.md), spec decisions 20 and 21, issues [#7](https://github.com/polarispixels/bathys/issues/7), [#8](https://github.com/polarispixels/bathys/issues/8), [#24](https://github.com/polarispixels/bathys/issues/24), [#40](https://github.com/polarispixels/bathys/issues/40)

---

## Intent

Give Bathys its one user and its one way in. Ryan signs in with a passkey and nothing else. A command on the server creates his account and prints a one-time link; that same command is how he gets back in if every device is lost. The shelf and the book pages stay public to read; once this ships, changing anything needs the passkey. (The first draft made the whole catalog private. Ryan chose public to read on December 6, 2026.)

## Goals

1. The only way to sign in is a passkey. There is no password, no reset email, and no two-factor code, because there is nothing for them to protect.
2. One command creates the account (once) and issues a one-time sign-in link, for first setup and for recovery.
3. After this release a signed-out visitor can read the shelf, the book pages, and the docs site, reach the sign-in page and the health check, and nothing else.
4. The app sends basic security headers, shares less about the user with the browser, and limits how fast the API can be called.

## Non-goals

- Screens for the catalog (step 1f).
- A content security policy. It needs a nonce on the inline scripts and care with Vite; it gets its own issue.
- More than one user.

---

## Decisions (December 5, 2026)

| # | Decision |
|---|---|
| 1 | **Passkey only** (Ryan, December 5, 2026). Fortify keeps one feature, passkeys. Password reset, email verification, two-factor, and password update are switched off, and their pages, routes, and tests are removed. |
| 2 | **The password route is shut, twice.** Fortify always registers `POST /login`. Its authentication callback is replaced with one that refuses everyone, and the account is created with a random password nobody ever sees. Either alone would do; both means a later change to one cannot quietly open a password door. |
| 3 | **`php artisan bathys:sign-in-link` creates the account and issues the link.** If no user exists it asks for a name and an email at an interactive prompt and creates the user. If one exists it uses that user. It refuses to make a second. It then prints a link that works once and expires after 15 minutes. Nothing secret is passed as a command argument, so nothing lands in shell history. |
| 4 | **The link signs the user in; registering a passkey is the next step, not part of the link.** The link is as strong as a passkey for the 15 minutes it lives, and only someone with SSH access to the server can make one, which spec decision 21 already names as the trust anchor. After signing in, Ryan lands on the security settings page, which already has the passkey screens. |
| 5 | **Opening the link shows a page with one button; pressing the button uses it up.** Chat apps and mail scanners fetch links to preview them. If a plain visit signed in, a preview would burn the link (or worse, be the one signed in). So `GET` only shows the page and `POST` does the work. |
| 6 | **Only a hash of the link's token is stored,** in a new `sign_in_links` table with its expiry and the time it was used. Issuing a new link cancels the older ones. A used, expired, or unknown link gets the same answer. |
| 7 | **Managing passkeys asks for a fresh confirmation,** as the starter kit already does, and a passkey can give it. A session that just came in through a one-time link counts as confirmed, since there may be no passkey yet to confirm with. |
| 8 | **The last passkey can be removed.** Recovery is the server command, so this cannot lock Ryan out for good, and refusing would add a rule nobody asked for. |
| 9 | **Everything but the shelf, the book pages, sign-in, the docs, and `/up` requires the session** (spec decision 20, revised December 6, 2026: public to read, private to change). The first draft sent a signed-out visitor from `/` to the sign-in page. After signing in, Ryan lands on `/`. The starter kit's empty dashboard page is removed. |
| 10 | **Three security headers on every response:** `X-Content-Type-Options: nosniff`, `X-Frame-Options: DENY`, `Referrer-Policy: strict-origin-when-cross-origin`. HSTS stays at the web server ([#20](https://github.com/polarispixels/bathys/issues/20)). |
| 11 | **The browser is told only the user's id, name, and email.** The shared `auth.user` prop was the whole model. |
| 12 | **The API is limited to 120 requests a minute per session or address.** The contract gains a 429 response first (contract-first), and the error renderer now answers any HTTP error with its own status instead of 500. |
| 13 | **Deleting the account from settings is removed.** It asked for a password, and one user deleting themselves would leave an app nobody can enter without the server. |

## The pieces

```
app/Console/Commands/IssueSignInLink.php      bathys:sign-in-link
app/Auth/SignInLinks.php                      issue(User): string url; redeem(token): ?User
app/Models/SignInLink.php                     table sign_in_links
app/Http/Controllers/Auth/SignInLinkController.php   show (GET), store (POST)
app/Http/Middleware/SecurityHeaders.php
resources/js/pages/auth/sign-in-link.tsx      one button
resources/js/pages/auth/login.tsx             passkey button only
database/migrations/..._create_sign_in_links_table.php
```

Authentication is an adapter concern: none of this touches `core/`.

## The one-time link, step by step

1. On the server, `php artisan bathys:sign-in-link`. It prints `https://bathys.polarispixels.com/sign-in-link/<token>` and when it expires.
2. Ryan opens it on his phone. The page shows one button. It does not say who it will sign in, so a guessed address reveals nothing.
3. Pressing it sends a `POST`. If the token's hash matches an unused, unexpired row, the row is marked used, the session is regenerated and signed in, and marked as freshly confirmed. Otherwise the page says the link is no longer good.
4. He lands on security settings and registers a passkey on that device, then signs in on a second device with the first passkey (or a second link) and registers another (spec decision 21).

The token is 64 random characters. The redeem route is rate limited (6 a minute per address).

## Edge cases

- The command run twice in a row: the first link stops working.
- The command run when two users somehow exist: it refuses and says so.
- The command run without a terminal (no prompt possible) when no user exists: it fails with a message; it never invents a name.
- An email that is not an email, or a blank name: asked again.
- A link opened while already signed in: it still works (recovery on a device with a stale session), and replaces the session.
- `POST /login` with any email and password: refused, same message every time.
- The old password reset, two-factor, verification, and registration addresses: 404.
- A signed-out request to `/api/...`: still a 401 document. A signed-out request to `/` or a book's page: served as before. **Public to read, private to change** (Ryan, December 6, 2026); this replaces the earlier plan to put the shelf behind sign-in.

## Production data

One new table (`sign_in_links`), added by a migration that touches nothing else. The `users` table keeps its unused two-factor columns; dropping columns is a destructive change that buys nothing now.

Creating the account is a write to the production database, and it is Ryan's to do: he runs the command over SSH and registers his passkeys. `docs/deployment.md` gets the exact steps.

## Security review

Required (`security-reviewer`): this is the front door. Points to check: no way to sign in without a passkey or a live link; token entropy, hashing, single use under two requests at once, timing; no user enumeration; session fixation; the confirmation shortcut in decision 7; what a signed-out visitor can still reach; headers present on every response type.

## Out of scope

- A content security policy (new issue).
- `SESSION_DOMAIN` and secure cookie settings in Forge: checked by Ryan during setup, recorded in the deployment doc.
