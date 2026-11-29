---
name: chat-direct-messages
description: Plan (owner 2026-11-29, poll 274): the panel chat leaves the corner for the Workspace's frame; the team's talks become direct messages (channel kind direct), visitors stay in chat; CD1 to CD7
priority: 6
---

## What is asked?
- Owner (2026-11-29, message 15991): the chat's balloon lies on Save buttons; "sohbeti workspace aktifken workspace sohbeti tadında sürdürme yolu yapalım"; "slack te direkt mesajlar diye bir özellik vardı sanırım, o şekilde olacak."
- Owner (the architect's window): the chat always opens in the Workspace's frame; with the Workspace off it holds talks only and a card for the Workspace (`ui/chat-entry-drawing.md`, boards S1 to S4).
- Owner (poll 274): "Ekip Çalışma Alanı'nda, dış konuşma sohbette" (`workflow/decisions-made-schema-59.md`).
- The code today: `chat-direct-messages-census.md`.

## Which rule holds after it?
- Nothing of the chat floats in the panel. The chat opens from the main menu: the row "Chat" while the Workspace is off, the Workspace's row while it is on.
- A talk between two people of the team is a direct message: a `ws_channels` row of kind `direct` whose two members are its people. They alone read it; it is never opened for inspection.
- A talk with a visitor, a customer or an account outside the team stays a chat conversation in `chat_*`, drawn in the same frame under "Site visitors" by the chat's own code.
- The team is `ws_rights()['member']`, whatever the Workspace's switch. Direct messages and the visitors' talks are on while "Chat" is on (`pg_chat_enabled()`); channels and tools need the Workspace.
- A direct message takes messages only: text, files, voice, reactions, replies, one's own edit and delete, search, a call. Nothing that makes an item (a task, a poll, a note, a discussion, a flow) and nothing that manages a channel.

## What must it never do?
- Show a direct message to anybody but its two people: no list, picker, search, inspection, export, API, MCP, webhook, flow or agent's brief reads it.
- Let a `ws_` screen, action or file reach an account outside the team (`workspace/workspace-module-decisions.md`): such an account keeps the chat's own page.
- Touch a visitor's talk, the site's balloon, the "Chat on the site" switch or the Privacy centre's "Site chats" rule.
- Lose a line of an old team talk in the move, or move a talk one of whose sides is outside the team.
- Add a table or a column: the kind is one more value of `ws_channels.kind`, widened as `mailbox` was.

## Which steps? (tests red first; each waits for the one before it)
- CD1 (M) the chat leaves the corner: its page, the "Chat" row, the doors. Opened on a sandbox. Closes #12515.
- CD2 (M) after CD1: the kind `direct` on the server: who may talk, the pair's row, the gates, the two inventories. No screen.
- CD3 (M) after CD2: direct messages in the Workspace's list and channel view. Opened on a sandbox.
- CD4 (M) after CD3: the Workspace off: the frame with talks only and the card. Opened on a sandbox.
- CD5 (S) after CD4: the team's old talks moved by a migration step; the chat pairs no two people of the team.
- CD6 (M) after CD5: "Site visitors" in the frame, the row's last form. Opened on a sandbox.
- CD7 (S) close-out after CD6: the lasting facts to `workspace/` and `ui/`; this plan's eight files deleted.
- Detail: `chat-direct-messages-steps.md` (CD1), then `-steps-2.md` to `-steps-5.md` (CD2 to CD5, a file a step), `-steps-6.md` (CD6, CD7).
- One worker at a time: the steps share the chat's and the Workspace's scripts.

## What is not covered?
- A direct message with an agent or an assistant, and an agent carrying a talk into a channel it makes or prepares (message 15991): the architect's next plan, after a census of the agents' tiers. The drawing's "Pinegrap AI" row comes with it.
- Direct messages in the API and MCP: closed here.
- A talk of three or more: a private channel does that.

Related: docs/memory/plans/chat-direct-messages-census.md, docs/memory/ui/chat-entry-drawing.md, docs/memory/workflow/decisions-made-schema-59.md
