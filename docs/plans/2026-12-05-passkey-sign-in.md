# Passkey-Only Sign-In (Step 1e, Part Two) Implementation Plan

> **For agentic workers:** REQUIRED SUB-SKILL: Use superpowers:subagent-driven-development (recommended) or superpowers:executing-plans to implement this plan task-by-task. Steps use checkbox (`- [ ]`) syntax for tracking.

**Goal:** Ryan signs in with a passkey and nothing else; a server command creates his account and issues a one-time sign-in link; the catalog is private.

**Architecture:** Fortify keeps only its passkey feature. A small adapter (`SignInLinks`) issues and redeems hashed, single-use tokens. Middleware adds security headers. Nothing in `core/` changes.

**Tech Stack:** Laravel 13, Fortify 1.41 with `laravel/passkeys`, Inertia v3 with React, Pest.

**Spec:** [`docs/designs/2026-12-05-passkey-sign-in-design.md`](../designs/2026-12-05-passkey-sign-in-design.md). Its Decisions table and "step by step" section fix the behavior.

## Global Constraints

- No secret values in code, tests, commands, or docs. Tests use made-up tokens and factory users.
- Nothing in `core/` changes. Never weaken an architecture test.
- Use the `fortify-development` skill and the Boost `search-docs` tool before relying on a Fortify, passkeys, or Inertia v3 API; read the vendor source where the docs are silent. Activate `inertia-react-development` for page work.
- Removing a starter-kit feature removes its routes, pages, components used by nothing else, and its tests together (Ryan approved removing password, reset, and two-factor on December 5, 2026). Do not delete any other test.
- Tests make no external calls. WebAuthn ceremonies are not driven in tests; passkey rows are created through the package's factory or model where a test needs one.
- No em dashes in copy, comments, or docs. UI copy is plain and short.
- Before each commit: `vendor/bin/pint --dirty --format agent`, then `composer ci:check` on its own (never piped). Local Postgres must be up.

## Review Focus

1. No request can sign in with a password: `POST /login` with a real user's correct password is refused. Pinned in Task 1.
2. A sign-in link works exactly once, including when two requests race, and never after 15 minutes. Pinned in Task 2.
3. A link preview (a `GET`) never signs anyone in and never uses the link up. Pinned in Task 2.
4. A signed-out visitor can reach only: the shelf and the book pages (to read), the sign-in page, the link page, the passkey sign-in endpoints, `/docs` and `llms.txt`, `/up`, and `.well-known/passkey-endpoints`. Pinned in Task 3 with a walk over every registered route.
5. The command never creates a second user and never prints or stores the raw token anywhere but its own output. Pinned in Task 2.

---

### Task 1: Fortify down to passkeys

**Files:**
- Modify: `config/fortify.php`, `app/Providers/FortifyServiceProvider.php`, `app/Models/User.php`, `routes/web.php`, `routes/settings.php`, `app/Http/Controllers/Settings/SecurityController.php`, `app/Http/Controllers/Settings/ProfileController.php`, `resources/js/pages/auth/login.tsx`, `resources/js/pages/settings/security.tsx`, `resources/js/pages/settings/profile.tsx`, navigation components that link to removed pages
- Delete: `resources/js/pages/auth/{forgot-password,reset-password,two-factor-challenge,verify-email}.tsx`, `resources/js/pages/dashboard.tsx`, `app/Actions/Fortify/{CreateNewUser,ResetUserPassword}.php`, components and tests that only serve the removed features (`tests/Feature/Auth/{EmailVerificationTest,PasswordResetTest,RegistrationTest,TwoFactorChallengeTest,VerificationNotificationTest}.php`, `tests/Feature/DashboardTest.php`, the two-factor and password parts of `tests/Feature/Settings/SecurityTest.php` and `tests/Feature/Auth/AuthenticationTest.php`, the delete-account part of `ProfileUpdateTest.php`)
- Create: `tests/Feature/Auth/PasskeyOnlyTest.php`

**Interfaces (produces):**
- `config('fortify.features')` is exactly `[Features::passkeys(['confirmPassword' => true])]`; `config('fortify.home')` is `/`.
- `Fortify::authenticateUsing(fn () => null)` in `FortifyServiceProvider`.
- `User` no longer implements `MustVerifyEmail` or uses `TwoFactorAuthenticatable`.
- `auth/confirm-password` stays (passkey confirmation uses it) but offers only the passkey.

- [x] **Step 1: Write `PasskeyOnlyTest`.** `POST /login` with a factory user's correct password leaves the visitor a guest; `GET` of `/forgot-password`, `/reset-password/x`, `/register`, `/two-factor-challenge`, `/email/verify`, `/dashboard` are 404 and `POST /forgot-password`, `POST /reset-password`, `POST /register`, `POST /two-factor-challenge`, `PUT /settings/password`, `DELETE /settings/profile` are 404 or 405; `GET /login` renders `auth/login` and its props do not offer a password reset; `GET /passkeys/login/options` answers 200 for a guest; `POST /user/confirm-password` with the correct password does not confirm (the session has no `auth.password_confirmed_at`); a signed-in user is redirected to `/` from `/login`.
- [x] **Step 2: Run it.** Expected: FAIL.
- [x] **Step 3: Implement,** removing what the list above names. Keep `tests/Feature/RegistrationClosedTest.php`. Update the login page to one "Sign in with a passkey" action using the existing passkey components.
- [x] **Step 4: Run** `composer ci:check` and `npm run build`. Expected: PASS, with no reference left to a removed page or route (`grep` for `two-factor`, `forgot-password`, `reset-password`, `verify-email`, `dashboard` in `resources/js` and `routes`).
- [x] **Step 5: Commit** `feat(auth): passkey is the only way to sign in`.

### Task 2: The account command and the one-time link

**Files:**
- Create: `database/migrations/2026_12_06_000030_create_sign_in_links_table.php`, `app/Models/SignInLink.php`, `app/Auth/SignInLinks.php`, `app/Console/Commands/IssueSignInLink.php`, `app/Http/Controllers/Auth/SignInLinkController.php`, `resources/js/pages/auth/sign-in-link.tsx`, `tests/Feature/Auth/SignInLinkTest.php`, `tests/Feature/Auth/IssueSignInLinkCommandTest.php`
- Modify: `routes/web.php`, `app/Providers/FortifyServiceProvider.php` or `AppServiceProvider` (a `sign-in-link` rate limiter, 6 a minute per address)

**Interfaces (produces):**
- Table `sign_in_links`: `id`, `user_id` (foreign key, cascade), `token_hash` (64 characters, unique), `expires_at` (timestamp with time zone), `used_at` (nullable, with time zone), timestamps.
- `App\Auth\SignInLinks`: `issue(User $user): string` (the full URL; deletes that user's earlier links; stores only `hash('sha256', $token)`; token from `Str::random(64)`), `redeem(string $token): ?User` (one atomic `UPDATE ... WHERE token_hash = ? AND used_at IS NULL AND expires_at > now()` that sets `used_at`; returns the user only when exactly one row changed), `LIFETIME_MINUTES = 15`.
- Routes: `GET /sign-in-link/{token}` name `sign-in-link.show`, `POST /sign-in-link/{token}` name `sign-in-link.store`, both `throttle:sign-in-link`, token constrained to `[A-Za-z0-9]{64}`.
- `store`: on success `Auth::login($user)`, `session()->regenerate()`, `session()->put('auth.password_confirmed_at', time())`, redirect to `route('security.edit')`. On failure, back to the show page with a plain error; same response for unknown, used, and expired.
- `show`: renders `auth/sign-in-link` with the token only. It does not say whether the token is good.
- Command signature `bathys:sign-in-link`; exit code 0 on success, 1 on refusal.

- [x] **Step 1: Write the tests.** `SignInLinkTest`: `GET` renders the page, leaves the visitor a guest, and leaves `used_at` null; `POST` signs in, marks the link used, sets the confirmation time, redirects to security settings; a second `POST` of the same token is refused and leaves the visitor a guest; an expired link (travel 16 minutes) is refused; an unknown token is refused with the same status and message as a used one; issuing a second link kills the first; the stored `token_hash` is not the token and the token appears nowhere in the table; `redeem` called twice in a row returns the user once then null (the atomic update); a signed-in user redeeming a link gets a new session id; a malformed token is 404; the seventh request in a minute is 429. `IssueSignInLinkCommandTest`: with no users it asks for a name and an email, creates one user with a password that is not blank and that `Hash::check('', ...)` and `Hash::check('password', ...)` reject, and prints a URL matching the route; with one user it asks nothing and prints a link for that user; with two users it exits 1 and creates no link; a bad email is asked again; with no users and `--no-interaction` it exits 1 and creates nothing; the printed token redeems.
- [x] **Step 2: Run them.** Expected: FAIL.
- [x] **Step 3: Implement.** Use Laravel Prompts (`text()`) for the questions. The page has a heading, one sentence, and one button that posts with Inertia's form helper.
- [x] **Step 4: Run** `composer ci:check`; then on the test database only (`DB_DATABASE=bathys_test DB_URL=` prefix) `php artisan migrate:fresh --force`, `php artisan migrate:rollback --step=1 --force`, `php artisan migrate --force`, each exit 0.
- [x] **Step 5: Commit** `feat(auth): a server command that creates the account and issues a one-time sign-in link`, body `Closes #7` and `Closes #8` are NOT used here (the issues close when Ryan has signed in); use `Refs #7, #8`.

### Task 3: Public to read, private to change; headers, a narrower user prop, and an API limit

Revised December 6, 2026. Ryan chose "public to read": anyone can browse the shelf and the book pages, and only he, signed in, can change anything. The original task made `/` private.

**Files:**
- Create: `app/Http/Middleware/SecurityHeaders.php`, `tests/Feature/SecurityHeadersTest.php`, `tests/Feature/PublicSurfaceTest.php`
- Modify: `bootstrap/app.php`, `routes/api.php`, `app/Http/Api/ApiErrorRenderer.php`, `app/Http/Middleware/HandleInertiaRequests.php`, `resources/js/types` for the shared user, `resources/js/pages/shelf.tsx`, `resources/js/pages/book.tsx`, `tests/Feature/Api/ApiErrorsTest.php`. The contract already has the 429 response and the `rate_limited` code (0.5.0).

**Interfaces (produces):**
- `/` and `/books/{id}` stay public. Every route that changes anything, and all of `/api`, requires `auth`.
- `SecurityHeaders` appended to the global middleware stack so it covers web, API, docs, and error responses: `X-Content-Type-Options: nosniff`, `X-Frame-Options: DENY`, `Referrer-Policy: strict-origin-when-cross-origin`.
- Shared prop `auth.user` is `null` or exactly `{id, name, email}`.
- API routes carry `throttle:api`; limiter `api` is 120 a minute keyed by user id, or by address for a guest.
- `ApiErrorRenderer`: any `HttpExceptionInterface` not already mapped is answered with its own status and headers; 429 has code `rate_limited`; statuses the contract does not name still render as an error document.
- The footer of the shelf and the book page: a guest sees a "Sign in" link to `/login`; a signed-in user sees their name and a "Sign out" button (a POST to `logout`).

- [x] **Step 1: Write the tests.** `PublicSurfaceTest`: walk every registered route (`Route::getRoutes()`), skip a fixed allowlist by name (`home`, `books.show`, `login`, the passkey login routes, `sign-in-link.show`, `sign-in-link.store`, `docs.*`, the passkeys well-known route, the health route, `storage.local*` if present), and assert every other route's gathered middleware contains `auth` (or `auth:web`); assert the allowlist entries all exist, so a renamed route cannot hide; assert every allowlisted route that is not GET or HEAD is one of the sign-in routes. `SecurityHeadersTest`: the three headers on `/`, `/login`, `/docs`, a 404, and an `/api/books` 401. A test that the shared `auth.user` is null for a guest and has exactly the keys `id`, `name`, `email` when signed in, on `/` and on a book page. `ApiErrorsTest`: the 121st signed-in request in a minute is 429 `rate_limited` with a `Retry-After` header and matches the contract; a `PostTooLargeException` thrown for an `/api` request renders 413 as an error document, not 500.
- [x] **Step 2: Run them.** Expected: FAIL.
- [x] **Step 3: Implement.**
- [x] **Step 4: See the route walk fail once:** remove `auth` from one settings route temporarily, run `PublicSurfaceTest`, restore. Report the failing line.
- [x] **Step 5: Run** `composer ci:check` and `npm run build`. Expected: PASS.
- [x] **Step 6: Commit** `feat(security): public to read and private to change, security headers, and an API rate limit`, body `Closes #24`, `Refs #40`.

### Task 4: Docs and release (top-level session)

- [x] `docs/deployment.md`: the first sign-in and recovery steps, and the two Forge settings to confirm. Spec decisions; roadmap; `CHANGELOG.md`; `README.md`; `package.json`; design status. A new issue for the content security policy.
- [x] Review by `reviewer` and `security-reviewer`; fixes landed.
- [x] The merge adds a table in production. Ryan asked for sign-in to ship (December 6, 2026).
- [ ] Release checklist; confirm the live version, that `/` still lists 49 books for a guest, `/login` loads, and `/api/books` answers 401.
- [ ] Hand Ryan the setup steps (run the command over SSH, register two passkeys, confirm the Forge settings). #7 and #8 close when he has signed in.
