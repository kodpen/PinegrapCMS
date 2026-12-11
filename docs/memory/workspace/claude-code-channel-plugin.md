---
name: claude-code-channel-plugin
description: The Claude Code channel plugin for the Workspace (kodpen/pinegrap-claude-channel, 0.1.0, 2026-12-11): what it does, its tools, what was tried on a site and what was not, the directory
---

## What is it?
- Step A8 of the plan `agent-channel`: a request made to an application agent arrives in a running Claude Code session as a channel event, and the session answers with the plugin's tools. Repository `kodpen/pinegrap-claude-channel`, private, version 0.1.0 on `main` (2026-12-11).
- A Node (18 or newer) MCP server over stdio, no dependency, no build step. It declares `claude/channel` and not `claude/channel/permission`, so approvals stay with the person at the terminal.
- Plugin name `pinegrap-channel`, marketplace `kodpen-pinegrap`. Claude Code asks for its settings (site address, key, secret, an optional list of senders); a plain server reads only `PINEGRAP_CHANNEL_SITE`, `_KEY`, `_SECRET`, never the general `PINEGRAP_*` variables.

## How does a request reach the session?
- The server first sends a "hello" event with a code. Until the session calls `listen` with that code the site is not read and nothing is claimed: a session not registered as a channel drops events silently, so a claimed request would be lost.
- Then the queue is read every 15 seconds (never under 5). A `queued` request is claimed, its brief read and handed over as an event. Errors double the wait up to 5 minutes; a 401 stops it.
- Every text from the site stands between two lines with a random mark, as data. The secret goes only in the Authorization header: in no event, tool result or log line.
- A sender outside the optional list: the request is closed with `fail`, never handed over.

## Which tools?
- `listen`, `reply`, `fail`, `progress` (at most one in 30 seconds), `context`, `record` (channel memory), `react`, `post`. `listen` and `progress` are not in the plan.

## How was it tried?
- 66 unit tests (`npm test`) and the server process against a stand-in site (`npm run trial`); `claude plugin validate . --strict --profile directory` passes.
- On a development site (2026-12-11, Claude Code 2.1.330, a plain server, auto permission mode): the hello event and `listen`, a mention claimed, its brief, `context`, then `reply`. The answer stood under the message, marked "answered", a minute later.
- Not tried on a site: the install as a plugin, the default permission mode's questions, `fail`, `progress`, `record`, `react`, `post`, a scheduled wake, a half-done request claimed again, a start without the flag.
- A plain server is started with the three variables set: `claude mcp add pinegrap -- node <folder>/server.js`, then `claude --dangerously-load-development-channels server:pinegrap`.

## What changed in Claude Code since the trial of 2026-10-28?
- `claude-code-channel-check.md` holds that trial. A server that speaks revision 2026-07-28 is not registered as a channel: the plugin refuses the `server/discover` probe and is initialised on 2025-11-25; no `MCP_PROTOCOL_NEGOTIATION` is needed.
- A plugin declares `channels: [{server, displayName, userConfig}]` in `plugin.json`; it is started as `plugin:<name>@<marketplace>` or `server:<name>`.
- An organisation can list its own channel plugins (`allowedChannelPlugins`); they start with `--channels`, no development flag.
- The development flag is ignored with `-p` and in the Agent SDK; the desktop application and cloud sessions have no documented channel path.

## What is left, and whose is it?
- Before it is public a person tries the plugin install: `marketplace add`, `install`, the settings question, where the secret is kept.
- The owner makes it public and submits it. No page says how Anthropic's channel list is entered; the documented way is the plugin directory. The site's address is each user's own, so no `network.hosts` can be declared: the ground of the first plugin's refusal (`api/claude-plugin-refusal.md`).

Related: docs/memory/workspace/claude-code-channel-check.md, docs/memory/workspace/agent-doors.md, docs/memory/plans/agent-channel-steps-2.md
