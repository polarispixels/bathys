# ADR-0013: MCP Clients Sign In With OAuth Through Passport

- **Status:** Accepted
- **Date:** December 6, 2026
- **Decided by:** Ryan Grissinger, on Claude's recommendation
- **Related:** [ADR-0009](0009-mcp-server-inside-laravel.md), [MCP design](../designs/2026-12-06-mcp-server-design.md)

## Context

Ryan wants three clients to manage his catalog through the MCP server: the Claude app (claude.ai, desktop, phone), Claude Code, and OpenClaw. The server must know that a request comes from Ryan. The site itself signs in with passkeys only, through Fortify, and has no API tokens.

The Claude app connects to a custom MCP server only through OAuth. Claude Code and OpenClaw accept OAuth too, and also a fixed bearer token.

[ADR-0009](0009-mcp-server-inside-laravel.md) left the package and transports to be confirmed when Phase 2 began, and kept both stdio and HTTP open.

## Decision

- **OAuth 2.1 through Laravel Passport,** wired by `laravel/mcp`'s `Mcp::oauthRoutes()`. A client registers itself, sends Ryan to `/oauth/authorize`, where he signs in with his passkey (if he is not already) and presses Approve. The MCP route requires `auth:api`.
- **HTTP only** (`POST /mcp`). No stdio server.
- **Signing keys** are generated on the server, once, into the shared `storage/` by the deploy script. They never pass through the repository.
- Passport's device-code grant is switched off; its token and client management routes stay off (their default).
- **Limits, from the security review:** clients may register only redirect addresses on `claude.ai`, `claude.com`, or the loopback address (`config/mcp.php`), so a look-alike client cannot collect an approval code on its own site; access tokens last an hour and refresh tokens 30 days (Passport's default is a year for both, and there is no screen yet to cut a client off); `/mcp` requires the `mcp:use` scope; registration is limited to five an hour per address. A new kind of client with another callback address needs a line in `config/mcp.php`.

## Reasoning

- **One method for all three clients.** A token would leave out the Claude app, which Ryan named first.
- **No secret to copy.** Approving a client is a sign-in, not a token pasted into three config files (the global rule: secrets never sit in a command or a file).
- **It is the documented path.** Laravel recommends Passport for MCP servers because MCP clients expect OAuth; `laravel/mcp` provides the discovery documents and the approve screen.
- **stdio would edit the wrong database.** A local process runs against the local copy, not Ryan's catalog on the server.

## Alternatives Considered

- *Sanctum or a custom bearer token.* Smallest change, but the Claude app cannot use it.
- *A separate MCP program calling the JSON:API.* Already rejected by ADR-0009.

## Consequences

- Two production dependencies (`laravel/mcp`, `laravel/passport`) and five `oauth_*` tables.
- Anyone can register a client (that is how OAuth discovery works for MCP), so registration is throttled. A registered client can do nothing until Ryan signs in and approves it.
- Forge's copy of the deploy script must carry the key-generation line ([deployment](../deployment.md#deploy-script)).
- Passport's own controller performs the sign-in check on the authorize screen. Middleware added to a vendor route at boot would not survive `artisan optimize` caching the routes, so the public-surface test lists that route as checked in its controller.
- ADR-0009's "keep both transports" is narrowed to HTTP by this record.
