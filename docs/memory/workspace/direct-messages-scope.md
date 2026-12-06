---
name: direct-messages-scope
description: What a direct message does not do, and why: no close or delete of the whole talk, no typing line, no "AI Chat", only its two people's own session over the API, no talk of three, no agent yet
---

## Can a direct message be closed or deleted whole?
- No. Architect (2026-11-29): Close and Delete conversation by rank stay the chat's (`pg_chat_can_manage()`), for a visitor's talk or one with an account outside the team. In a direct message each person edits and deletes their own lines, as in a channel; the owner asked for direct messages "as in Slack" (message 15991).

## Why is there no typing line?
- The Workspace's channel view has none and none was added for direct messages. The chat's talk (`workspace.php?chat=N`) keeps its own.

## Where is "AI Chat"?
- Staff's search of the help pages (`ui/chat-window-close-delete-ai.md`) is no direct message: it stays the chat's row, last in "Site visitors" (`?chat=ai`, `direct-messages-site-visitors.md`).

## What was left out on purpose?
- MCP, an application key and an OAuth connection: 404 on a direct message, 403 on `/workspace/directs`. Owner (2026-12-07): the API is open to the two people's own team devices session; reading is in (`api/api-workspace-directs.md`), writing, sync and the inbox are step GD2 of `plans/workspace-api-catch-up-direct.md`.
- A talk of three or more: a private channel does that.
- A direct message with an agent or an assistant, an agent carrying a talk into a channel, and the drawing's "Pinegrap AI" row (`ui/chat-entry-drawing.md`): the architect's next plan, after a census of the agents' tiers.
- No table or column was added: `direct` is one more value of `ws_channels.kind` (step 11.0.294), widened as `mailbox` was.

Related: docs/memory/workspace/direct-messages.md, docs/memory/workspace/workspace-module-decisions.md
