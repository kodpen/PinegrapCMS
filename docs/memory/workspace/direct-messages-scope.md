---
name: direct-messages-scope
description: What a direct message does not do, and why: no close or delete of the whole talk, no "AI Chat", only its two people's session over the API, no talk of three or agent; typing line, Mark as unread
---

## Can a direct message be closed or deleted whole?
- No. Architect (2026-11-29): Close and Delete conversation by rank stay the chat's (`pg_chat_can_manage()`), for a visitor's talk or one with an account outside the team. In a direct message each person edits and deletes their own lines, as in a channel; the owner asked for direct messages "as in Slack" (message 15991).

## Does a direct message show who is writing?
- Yes, since #15927: the typing line of a channel and a discussion, over the writing box (`channel-typing-line.md`). Before it neither the channel view nor a direct message had one. The chat's talk (`workspace.php?chat=N`) keeps its own.
- Its menu also has "Mark as unread" (`channel-mark-unread.md`), shown in More's place, as More holds nothing else there; the Site API's route takes a direct message's id.

## Where is "AI Chat"?
- Staff's search of the help pages (`ui/chat-window-close-delete-ai.md`) is no direct message: it keeps the chat's address (`?chat=ai`) and stands last among the assistants in the list's "Chats" (`workspace-menu-chats.md`).

## What was left out on purpose?
- MCP, an application key and an OAuth connection: 404 on a direct message, 403 on `/workspace/directs`. Owner (2026-12-07): the API is open to the two people's own team devices session: reading, writing one's own lines, reactions, the read mark, the sync and the inbox (`api/api-workspace-directs.md`).
- A talk of three or more: a private channel does that.
- A direct message with an agent or an assistant, an agent carrying a talk into a channel, and the drawing's "Pinegrap AI" row (`ui/chat-entry-drawing.md`): the architect's next plan, after a census of the agents' tiers.
- No table or column was added: `direct` is one more value of `ws_channels.kind` (step 11.0.294), widened as `mailbox` was.

Related: docs/memory/workspace/direct-messages.md, docs/memory/workspace/workspace-module-decisions.md
