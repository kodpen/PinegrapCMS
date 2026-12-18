---
name: workspace-read-all-scope
description: The Workspace list's Mark all as read reads every row Unread lists, direct messages and assistant talks too (architect, 2026-12-18, asked from #16258): why, what stays out
---

## Which rows does "Mark all as read" read?
- Architect (2026-12-18, agent channel message 3492): every row the Unread filter lists: channels and discussions, people's direct messages, assistant talks. Archived channels and mailbox rooms stay out; each row still goes through `ws_can_read_channel()`.
- The confirmation counts the same rows and says "Mark N conversations as read?", since N holds rows that are no channels.
- `POST /workspace/channels/read-all` uses the same `ws_read_all()` and reads the same rows.

## What was wrong before?
- #16237 widened the Unread count and the list to people and assistants. `ws_read_all()` was written when the list held channels only and left direct messages and assistant talks out, so the dialog said "Mark 3 channels as read?" and read fewer, or none (#16258).

## Why does the button follow the count, and not the count the button?
- Owner (2026-11-22, `workflow/decisions-made-workspace-48.md`): a way to read all that is new at once.
- The bell's rule is the same: its "Mark all as read" reads the rows the person sees (`ui/bell-read-rule.md`).

Related: docs/memory/workspace/workspace-menu-unread.md, docs/memory/workspace/workspace-menu-chats.md
