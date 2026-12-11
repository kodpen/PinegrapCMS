---
name: claude-skills-trial
description: Trial of the skills a site serves over MCP on the test site (2026-12-11): what mcp.php answers with no token, how Claude Code signs in to a connector or a server, what stopped it, what is left
---

## How far did the trial of 2026-12-11 get?
- Not to a skill. No app was connected to the test site, so nobody has yet seen Claude list a site's skill, load one or call a tool from one. Step KS4 of plan `claude-site-skills` is still open.
- Seen: what `mcp.php` answers without a token, which Claude Code the Desktop app runs, and how Claude Code starts a sign-in. The site ran a build of `development` with the skills (`mcp-skills.md`).

## What does mcp.php answer without a token?
- `mcp.php` at the site root: 401 to a GET, to `initialize` and to `server/discover` alike, body `credentials_missing`, header `WWW-Authenticate: Bearer resource_metadata=".../.well-known/oauth-protected-resource/mcp.php"`. The capabilities, the skills one too, are seen only with a token.
- That document answers 200: `resource` is the address of `mcp.php`, the site is its one authorization server, 38 scopes, `bearer_methods_supported` `header`.
- `/.well-known/oauth-authorization-server` answers 200: the four endpoints under `oauth.php` (authorize, token, register, revoke), PKCE `S256`, `client_id_metadata_document_supported` true.

## Which Claude Code runs where?
- The Desktop app's Code tab runs its own copy, kept in the app's data folder under `claude-code/<version>/`: 2.1.335 on that day, so skills from MCP need no update there (`claude-skills-over-mcp.md` names the least version).
- `claude` on the command line is another install: 2.1.330, one too old. `claude update` is the owner's to run before a trial in a terminal.

## How does Claude Code sign in?
- `claude mcp list` showed the organization's two custom connectors for the site (one for `mcp.php` at the site root, one for the copy in the software folder) as "Needs authentication". A Code tab session does not list a connector in that state at all.
- A connector: `claude mcp login "<name as listed>"` prints a claude.ai address (`.../mcp/start-auth/...`). It asks for the claude.ai sign-in of the Desktop app's account, and the connector reaches only a Claude Code started afterwards.
- A server added by hand (`claude mcp add --transport http <name> <address>`; local scope is stored for the main repository folder, so every worktree's new session gets it): `claude mcp login <name>` builds the site's `oauth.php/authorize` address with client id `https://claude.ai/oauth/claude-code-client-metadata`, redirect `http://localhost:<port>/callback`, `S256`, `resource` and all 38 scopes. The site was not sent it.
- `claude mcp login` needs an interactive terminal: run from a session's shell it ends with "this isn't an interactive terminal", with `--no-browser` too. A session in auto mode is refused when it types it into the Terminal panel: the sign-in is the person's.

## What stopped the trial?
- claude.ai in the Desktop app's Browser pane: Settings > Connectors drew for a moment, then the page went to `/logout?involuntary=1` and the sign-in page. The test site was signed in there. No password is typed by a session.
- Claude in Chrome was not connected for the Desktop app's account.
- So nothing was seen of the consent screen for a connector, of the "Skills over MCP" switch under Organization settings > Connectors, or of a chat.

## What is left for the trial?
- The owner signs in to claude.ai in the Browser pane, or connects the root connector himself under Settings > Connectors. Then a chat with it on (are the skills listed, does `site-tour` or `orders` load, do its reads answer) and a new Code tab session (are they listed as `claude_ai_<connector>:<skill>`).
- KS6 waits for that answer.

Related: docs/memory/api/claude-skills-over-mcp.md, docs/memory/api/mcp-skills.md, docs/memory/api/claude-plugin-test-site.md, docs/memory/plans/claude-site-skills-steps.md
