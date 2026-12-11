---
name: claude-code-mcp-sign-in
description: How Claude Code signs in to a site's mcp.php (2026-12-11): the answer with no token, which Claude Code runs where and as whom, claude mcp login for a connector and a server
---

## What does mcp.php answer without a token?
- `mcp.php` at the site root: 401 to a GET, to `initialize` and to `server/discover` alike, body `credentials_missing`, header `WWW-Authenticate: Bearer resource_metadata=".../.well-known/oauth-protected-resource/mcp.php"`. The capabilities, the skills one too, are seen only with a token.
- That document answers 200: `resource` is the address of `mcp.php`, the site is its one authorization server, 38 scopes, `bearer_methods_supported` `header`.
- `/.well-known/oauth-authorization-server` answers 200: the four endpoints under `oauth.php` (authorize, token, register, revoke), PKCE `S256`, `client_id_metadata_document_supported` true.

## Which Claude Code runs where, and as whom?
- The Desktop app's Code tab runs its own copy, kept in the app's data folder under `claude-code/<version>/`: 2.1.335 on 2026-12-11. It works with the account the Desktop app is signed in with.
- `claude` on the command line is another install with its own sign-in (`claude auth status` names the account): 2.1.330 on that day, one below what skills from MCP need (`claude-skills-over-mcp.md`). `claude update` is the owner's to run.
- So `claude mcp list` on the command line can show a connector as "Needs authentication" that the Desktop app's account has connected: a connector's sign-in is per person.

## How does it sign in to a claude.ai connector?
- `claude mcp login "<name as claude mcp list shows it>"` prints a claude.ai address (`.../mcp/start-auth/...`). It asks for the claude.ai sign-in of that account, and the connector reaches only a Claude Code started afterwards.
- A Code tab session does not list a connector that needs a sign-in, and after the sign-in on claude.ai a new session did not list the organization's custom connector either (`claude-skills-trial.md`).

## How does it sign in to a server added by hand?
- `claude mcp add --transport http <name> <address>`: local scope is stored for the main repository folder, so every worktree's new session gets the server. `claude mcp remove -s local <name>` takes it back.
- `claude mcp login <name>` builds the site's `oauth.php/authorize` address with client id `https://claude.ai/oauth/claude-code-client-metadata`, redirect `http://localhost:<port>/callback`, `S256`, `resource` and all 38 scopes. The trial did not send it to the site.
- It needs an interactive terminal: run from a session's shell it ends with "this isn't an interactive terminal", with `--no-browser` too. A session in auto mode is refused when it types the command into the Terminal panel: the sign-in is the person's to make.

Related: docs/memory/api/claude-skills-trial.md, docs/memory/api/claude-skills-over-mcp.md, docs/memory/api/api-mcp-server.md
