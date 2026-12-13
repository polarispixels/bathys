# Managing the catalog from Claude (MCP)

Bathys has an MCP server, so Claude and OpenClaw can search, add, and edit books by conversation. This page covers connecting each client and what the tools do. The reasons are in the [design](designs/2026-12-06-mcp-server-design.md) and [ADR-0013](adr/0013-mcp-sign-in-with-oauth-through-passport.md).

**Server address:** `https://bathys.polarispixels.com/mcp`

## Connecting a client

Every client signs in the same way: it opens a Bathys page in the browser, you sign in with your passkey if you are not already, and you press **Approve**. There is no token to copy. Approve each client once.

### The Claude app (claude.ai, desktop, phone)

1. In Claude, open Settings, then Connectors, and add a custom connector.
2. Name it Bathys and give the server address above.
3. Press Connect, sign in to Bathys, and approve.

A connector added on claude.ai is available in the desktop and phone apps too.

### Claude Code

```bash
claude mcp add --transport http bathys https://bathys.polarispixels.com/mcp
```

Then, inside Claude Code, run `/mcp`, choose bathys, and authenticate. The browser opens the Bathys approve page.

### OpenClaw

```bash
openclaw mcp set bathys '{"url":"https://bathys.polarispixels.com/mcp","transport":"streamable-http","auth":"oauth"}'
openclaw mcp login bathys
```

The login command opens the Bathys approve page. Commands are from [OpenClaw's MCP docs](https://docs.openclaw.ai/cli/mcp/transports); check them against your installed version.

## What Claude can do

| Tool | What it does |
|---|---|
| `search-books` | Lists books, filtered by status (`shelf`, `wanted`, or both), text in the title or an author, a category name, or a depth. Notes are left out; `get-book` has them. |
| `get-book` | Shows one book. |
| `list-categories` | Lists the categories and how many books each holds. |
| `add-book` | Adds a book, on the shelf or wanted. Title and status are required; authors, ISBN, summary, depth, and categories are optional. |
| `update-book` | Changes any of a book's title, authors, ISBN, summary, inspectional notes, reading notes, status, depth, or categories. |
| `set-edition` | Chooses a book's edition: sets its ISBN and replaces its cover with that edition's cover from Open Library. Refused if another book has the ISBN. The response says whether the cover was replaced. |

Claude **cannot** remove a book, hide one, or create, rename, or remove a category. Categories are named in plain words; a name Bathys does not know is refused, with the names it does know.

**Repeats are refused** ([spec decision 30](spec.md#decisions-log)). A book is already in the catalog when it has the same ISBN, or the same title with an author in common (or no authors on one side). So "add these to my wishlist if I don't own them" is safe to ask: the books you own are refused, by name. One repeat is welcome: adding a wanted book **for the shelf** moves it to the shelf, which is how "I bought Atomic Habits" works.

## Things to try

- "What's on my Bathys wishlist?"
- "Add these to my wishlist unless I already own them: ..."
- "I bought Deep Work. Move it to the shelf."
- "I read Essentialism all the way through, carefully." (depth 4, analytical complete)
- "Add Productivity to Atomic Habits' categories." (Claude reads the book first, because a category list sent to `update-book` replaces the old one.)

## Disconnecting

Remove the connector in the client. Bathys has no screen yet for cutting off a client from the server side (for a lost device); until it does, ask Claude Code to revoke that client's tokens on the server.
