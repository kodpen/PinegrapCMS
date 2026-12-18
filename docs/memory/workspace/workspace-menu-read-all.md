---
name: workspace-menu-read-all
description: Mark all as read in the Workspace list: button, confirm "Mark N conversations as read?", ws_read_all() and its API route, direct messages and assistant talks included
---

## What does Mark all as read do?
- A ghost `pg-button-sm` at the Channels heading's right, only while Unread is chosen and something is new. `pgConfirm()` asks "Mark N conversations as read?", N the Unread count, people and assistants included (Mark as read / Cancel); then the panel action `ws_read_all`, then the list is asked again: on the channel screen through `hooks.reload` (`reloadChannels()`, threads too), elsewhere `ws_side` again with the old rows kept until the answer.
- After it the focus goes to the Unread segment. The dialog closes a widened rail or the phone's drawer; answered, `menu().openPanel()` opens the list again.
- `ws_read_all($viewer)` (`includes/workspace/channels.php`): every membership row with a message past its mark, and every channel holding an unread `ws_inbox` line of the reader, joined or not (#12562); direct messages and assistant talks included, archived channels and mailbox rooms left out. Each through `ws_can_read_channel()` and `ws_channel_mark_read()` up to its newest message, as on opening. Muted channels too.
- No other write; pure part `ws_read_all_marks()` (`tests/workspace_read_all_test.php`); API: `workspace-api-own-marks.md`. The API route (own session only) opens the direct-message and talk reads (`ws_api_direct_reads_open()`, `ws_talk_api_reach(true)`) before it, or `ws_can_read_channel()` would pass over them.

## Why does it read direct messages and assistant talks?
- Until #16284 `ws_read_all()` skipped them while the window counted them: "Mark 3 channels as read?" marked fewer or none.
- Architect (2026-12-18): it reads everything Unread lists; since N holds rows that are not channels, the sentence names conversations.

Related: docs/memory/workspace/workspace-menu-unread.md, docs/memory/workspace/workspace-api-own-marks.md, docs/memory/workspace/workspace-menu-chats.md
