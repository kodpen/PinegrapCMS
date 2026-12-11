---
name: claude-code-channel-plugin
description: The Claude Code channel plugin for the Workspace (kodpen/pinegrap-claude-channel, 0.1.0, 2026-12-11): what it does, its tools, how it was tried, what a person still tries, the directory
---

## What is it?
- Step A8 of the plan `agent-channel`: a request made to an application agent arrives in a running Claude Code session as a channel event, and the session answers through the plugin's tools. Repository `kodpen/pinegrap-claude-channel`, private, version 0.1.0 on `main` (2026-12-11).
- A Node (18 or newer) MCP server over stdio with no dependency and no build step. It declares `claude/channel` and not `claude/channel/permission`, so approvals stay with the person at the terminal.
- Plugin name `pinegrap-channel`, marketplace `kodpen-pinegrap`. Claude Code asks for its settings (site address, key, secret, an optional list of senders); a plain server reads only `PINEGRAP_CHANNEL_SITE`, `_KEY`, `_SECRET`, never the general `PINEGRAP_*` variables another agent on the machine may use.

## How does a request reach the session?
- The server first sends a "hello" event with a code. Until the session calls the tool `listen` with that code the site is not read and nothing is claimed: a session not registered as a channel drops events silently, and a claimed request would be lost.
- Then the queue is read every 15 seconds (never under 5; the site has no waiting read). A `queued` request is claimed, its brief read, and handed over as a channel event. Errors double the wait up to 5 minutes; a 401 stops the reading.
- Every text from the site stands between two lines with a random mark, as data. The secret goes only in the Authorization header: in no event, tool result or log line.
- A sender outside the optional list: the request is closed with `fail` and never reaches the session.

## Which tools?
- `listen`, `reply`, `fail`, `progress` (at most one in 30 seconds), `context`, `record` (channel memory), `react`, `post`. The plan named six; `listen` and `progress` were added.

## How was it tried?
- 66 unit tests (`npm test`, no network) and an end-to-end trial of the real server process against a stand-in site (`npm run trial`, `test/trial/site.js`). `claude plugin validate . --strict --profile directory` passes on Claude Code 2.1.330.
- Not tried: a Pinegrap site (a sandbox needs Linux here), and anything in an interactive session: the dialogs, the hello event, a request starting a turn, the answer written to the site, the plugin's install and its settings question.
- A person tries it with a throwaway agent's key: the three variables set, `claude mcp add pinegrap -- node <folder>/server.js`, then `claude --dangerously-load-development-channels server:pinegrap`.

## What changed in Claude Code since the trial of 2026-10-28?
- `claude-code-channel-check.md` holds that trial. A server that speaks revision 2026-07-28 is not registered as a channel: the plugin refuses the `server/discover` probe and is initialised on 2025-11-25; no `MCP_PROTOCOL_NEGOTIATION` is needed.
- A plugin declares `channels: [{server, displayName, userConfig}]` in `plugin.json`; it is started as `plugin:<name>@<marketplace>` or `server:<name>`.
- An organisation can list its own channel plugins (`allowedChannelPlugins`), which then start with `--channels` and no development flag.
- The development flag is ignored with `-p` and in the Agent SDK; the desktop application and cloud sessions still have no documented channel path.

## What is left, and whose is it?
- The interactive trial against a site: a person's.
- The owner makes the repository public and submits it. No page read says how Anthropic's default channel list is entered; the documented way is the plugin directory ("Plugin bundle"). The site's address is each user's own, so no `network.hosts` can be declared: the ground on which the first plugin was refused (`api/claude-plugin-refusal.md`).

Related: docs/memory/workspace/claude-code-channel-check.md, docs/memory/workspace/agent-doors.md, docs/memory/plans/agent-channel-steps-2.md
