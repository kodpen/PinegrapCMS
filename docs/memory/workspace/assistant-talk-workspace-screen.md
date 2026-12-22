---
name: assistant-talk-workspace-screen
description: A talk with an assistant in the Workspace: its row in the list's "Chats", ?assistant=<tag>, the head and body, the unread dot, the search heading, the top bar button
module: assistant_panel
---

## Where is the talk in the Workspace?
- Owner (2026-12-14, `workflow/decisions-made-product-233.md`): the talk with an assistant is a row of the Workspace's list, the same talk the panel's Assistant shows (`assistant-talk-server.md`, `ui/assistant-panel.md`).
- `workspace_side.js` draws the assistants in "Chats" under the people (or the door to Chat while direct messages are off), after a hairline (`workspace-menu-chats.md`). One row for each assistant the person may ask (Pinegrap AI, then Claude), talked with or not: the picture (20px, round), the name, the last line's time ("15:06" today, else "Yesterday" or a day), a dot while an answer waits unread. No count, drag, pin or row menu. Unread keeps a dot and the open row.
- Data: `ws_side_payload()['assistants']` = `ws_talk_side_for()` (`includes/workspace/assistant_talk_side.php`), one query for the person's talks (`kind = 'assistant' AND created_by = me`, the person's own membership row). Null, so no assistant rows, for a person out of the team, with "May use assistants" off, before step 11.0.323, or with no assistant switched on. Not in the list of talks with the Workspace off (no talk opens there).
- The channel screen's sync does not send the group: the dot is fresh on every page load and goes in place when the talk opens.

## How is a talk opened?
- `workspace.php?assistant=<tag>` (`CFG.assistant_talk`, `ws_talk_side_asked()`): an empty or unknown tag takes the first assistant. A row opens it in place (`hooks.openAssistant` → `showAssistant(key)` in `workspace.js`). Nothing is made on opening: the talk is made by its first line (`assistant_talk_send`).
- Any road to a talk's channel id (`?channel=N`, the palette, a notice) draws the talk too: `ws_channel_detail()['assistant_talk']` is its tag and `drawCenter()` hands it to `showAssistant()`.
- The top bar's button on the Workspace screen is a link, not a toggle: `pg_assistant_panel_workspace_button()` (`workspace.php?assistant=`), answered in place by `bindAssistantButton()`. No column is drawn on that screen; the `pg_assistant` bundle is loaded for the talk.
- The panel's "Open in Workspace" (`data-pg-assistant-workspace`) is set to `workspace.php?assistant=<the column's assistant>` once the talk is read.

## What does the talk show?
- Head: the way back on a phone, the picture (30px) and name over a lock and "Only you see this", "…" with New conversation (disabled before its row) and "Read my plans" (`assistant-own-plans.md`). No members, Channel info, call, pin, search or discussion.
- Body: `pgAssistantTalk.mount(holder, data, {id: 'ws_assistant', place: 'workspace', onPick})`, `onPick` (`ui/assistant-writing-box.md`) with the answer of `assistant_talk_open` (its new `channel_id`), as wide as a channel's message box (52rem). No about line: no screen is behind the question. Lines sent carry the place "Workspace" (`assistant_talk_send` takes `place = workspace`, else the panel).
- The screen's composer, commands list and mention list are not drawn. A holder taken off the page stops polling (`holder.isConnected` in `read()`).
- Folded rows, the Context row and the ring come with the panel's steps, through the same module.

## When is a talk read?
- `assistant_talk_open` (newest page) and an `assistant_talk_sync` that brings lines mark the talk read to its newest line (`ws_talk_side_read()` → `ws_channel_mark_read()`), in the panel and the Workspace alike.

## What does search give?
- `ws_message_search()` already finds a talk's lines for its person only (`ws_can_read_channel()`); `ws_talk_side_search_hit()` marks them with `assistant` and `assistant_name`. The search drawer lists them last under "Assistants"; a hit opens the talk.

Tests: `tests/workspace_assistant_talk_screen_test.php`. Related: docs/memory/workspace/direct-messages-screen.md, docs/memory/ui/assistant-panel.md
