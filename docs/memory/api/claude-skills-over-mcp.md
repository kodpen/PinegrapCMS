---
name: claude-skills-over-mcp
description: Skills over MCP in Claude (beta since 2026-11-24, read 2026-12-10): an MCP server serves skills beside its tools; where Claude loads them, the limits, what a server needs, what is not known
---

## What is it?
- In beta since 2026-11-24: an MCP server can serve skills beside its tools (`claude.com/changelog/mcp-servers-now-deliver-skills`). Claude finds them over the connection and loads one only when a task needs it; the person installs nothing, and a skill changes with the server.
- The server implements MCP's Skills extension (`modelcontextprotocol.io/extensions/skills/overview`, SEP-2640, identifier `io.modelcontextprotocol/skills`): a skill's files are resources under `skill://`, and the server lists its skills. A skill keeps the Agent Skills format, a `SKILL.md` with `name` and `description`.

## Where does Claude load them?
- Claude Code 2.1.331 or newer, in the terminal and the Desktop app's Code tab, rolling out in VS Code: from a server the person adds (`claude mcp add`), from a claude.ai connector and from a plugin's server (`code.claude.com/docs/en/mcp`, "Use skills from MCP servers"). A skill is called `<server>:<skill>`; a connector's server name gets the prefix `claude_ai_`.
- Claude's chat: the announcement names it as in beta too, on by default on Pro, Max and Ultra. Seen on 2026-12-11: claude.ai listed and loaded a site's skills from a custom connector of a Team organization (`claude-skills-trial.md`).
- No listing in the directory is needed: a custom connector and a server added by hand count.

## What limits it?
- Team and Enterprise: off until an Owner turns on "Skills over MCP" under Organization settings > Connectors, with the Skills setting on; not on the web for Enterprise yet.
- The Desktop app loads no skill from a connector. Not in cloud sessions, `claude -p` or the Agent SDK, and not with models older than Opus 4.8, Sonnet 5 and Haiku 5.5.
- A server shows at most 100 skills. Where Anthropic scans a skill (a directory connector added on claude.ai; a custom connector of an Enterprise organization that keeps scanning on) a text file holds at most 100 KB and a skill 400 KB, and a version loads only after it passes.
- "During the beta, Anthropic keeps skills off for some connectors, and no setting changes that."
- A server can change a skill at any time and a skill can tell Claude to run code, so Claude's pages tell people to add only servers they trust.

## What does a server need?
- MCP revision 2026-07-28 or newer over HTTP; `mcp.php` speaks it (`api-mcp-server.md`). What the extension asks and the nine skills a site serves from 2026.11.0: `mcp-skills.md`.

## What is not known?
- Whether Claude Code lists and loads the skills of a custom connector: on 2026-12-11 a Code tab session did not get the connector at all (`claude-skills-trial.md`).
- Claude's chat on other plans and in the mobile apps, and how the organization's "Skills over MCP" switch stood during the trial: its screen was not opened.

Related: docs/memory/api/claude-skills-trial.md, docs/memory/api/mcp-skills.md, docs/memory/api/api-mcp-server.md, docs/memory/api/mcp-resources-prompts.md, docs/memory/api/claude-plugin-refusal.md, docs/memory/plans/claude-site-skills.md
