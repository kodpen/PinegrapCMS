---
name: claude-plugin-census
description: Claude plugin bundle as Anthropic's pages state it (re-read 2026-12-08): folder and manifest, directory checks, publishing, which Claude app loads what, how a bundle asks for a site's address
---

## What is a plugin bundle?
- A folder holding `.claude-plugin/plugin.json` (only `name` required: kebab-case, at most 64 characters; not `claude`, `anthropic`, `official`, `plugin`, `mcp` or `test` as the whole name, nor starting `claude-`, `anthropic-`, `anthropics-`, `cc-plugin-`), beside it `skills/<name>/SKILL.md`, `commands/*.md`, `agents/`, `hooks/hooks.json` and `.mcp.json`.
- Listing fields in `plugin.json`: `icon` (a path such as `./icon.png`; the validator asks a square PNG or JPEG, 512-2048 px, under 2 MB, the pages give no size; taken only at the first save or submission), `documentationUrl`, `supportUrl`, `privacyPolicyUrl`, `termsOfServiceUrl` (all `https://`).
- The directory needs a `README.md` of at least 40 words (code blocks do not count) saying what it does, how to use it and what data it sends, and a `LICENSE` file or `license`.

## How is it published?
- From a public GitHub repository at `claude.ai/directory/manage` (Pro, Max, Ultra, Team or Enterprise; on Team/Enterprise an Owner). The first organization to submit a folder owns the listing; later versions are merges to the tracked branch, each commit scanned.
- A remote MCP server is submitted as a connector of its own as well, even when a plugin names it: two submissions. No page speaks of a server whose address differs per customer.

## What do the directory's checks block?
- Blocking: a path outside the folder, symlinks/submodules/LFS, `.DS_Store`-type files, credentials in any file, an unpinned `npx`/`uvx`, a non-`https` MCP `url` (a `${user_config.KEY}` reference or `""` passes), invalid JSON, a skill whose front matter does not parse.
- Held for a reviewer: a file over 256 KiB (not image/font; over 5 MiB stops validation), more than 512 files, binaries other than PNG/JPEG/GIF/WebP/SVG/fonts, a `.mcpb` bundle, a local server or script the validator cannot follow.
- A security scan flags undisclosed sending of data; a first submission that fails it is rejected.

## What does the Software Directory Policy ask? (page of 2026-10-27)
- Tool names at most 64 characters (5C); `title`, `readOnlyHint`, `destructiveHint` on every tool (5E); Streamable HTTP (5F); OAuth 2.0 (5D).
- No autonomous transfer of money (4A); no extraneous conversation data (1E); a privacy policy (3A); contact and support (3B); documentation (3C); a test account with sample data (3D); at least three working examples (3E).
- 3F: the developer verifies they own or control every endpoint, with one exception: a plugin may connect to any connector approved in the directory.

## Which Claude app loads what?
- Skills: chat, Cowork, Claude Code. Commands: chat loads them as skills, Cowork runs them as `/plugin:command`, Claude Code loads them. Agents and hooks: Cowork and Claude Code only. A top-level `bin/` stops chat and Cowork from installing it.
- A remote MCP server with a fixed `url`: on the plugin's Connectors tab in chat and Cowork (the person connects it), loaded directly in Claude Code.

## How can the bundle ask for the person's site address?
- `userConfig` in `plugin.json` (`type` string, `title`, `description`, `required`) and `"url": "${user_config.site_mcp_url}"` in `.mcp.json`: Claude Code prompts for it. `claude plugin validate` (2.1.281+) refuses a reference to an undeclared key.
- Chat ignores a server whose URL holds a `${user_config.*}` reference; Cowork ignores it when the option has no default and never prompts. There the person adds the site under Customize > Connectors as a custom connector; the bundle's skills still load and use its tools.
- Architect (2026-11-14, msg 2493): `${user_config}` URL; chat and Cowork users add the site by hand.

Related: docs/memory/api/claude-plugin-tool-check.md, docs/memory/api/claude-plugin-folder.md, docs/memory/api/claude-connector-listing.md
