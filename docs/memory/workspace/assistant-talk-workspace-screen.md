---
name: assistant-talk-workspace-screen
description: An assistant in the Workspace: its row in the list's "Chats" opens the panel's Assistant column, the roads that open it, its width beside the right panels, the unread dot, the search heading
module: assistant_panel
---

## Where is the talk in the Workspace?
- Owner (2026-12-26, `workflow/decisions-made-product-388.md`): the assistants keep their rows under the direct messages; a click opens that assistant in the panel's Assistant column (`ui/assistant-panel.md`) and the centre keeps what it showed. The Workspace has no talk screen of its own (#21209).
- `workspace_side.js` draws the assistants in "Chats" under the people (or the door to Chat while direct messages are off), after a hairline (`workspace-menu-chats.md`): one row for each the person may ask (Pinegrap AI, then Claude), talked with or not: picture, name, the last line's time, a dot while an answer waits unread. No count, drag, pin or row menu. Unread keeps a dot and the marked row.
- Data: `ws_side_payload()['assistants']` = `ws_talk_side_for()` (`includes/workspace/assistant_talk_side.php`), one query; each row's `channel` is its talk's id, 0 before the first line. Null for a person out of the team, with "May use assistants" off, or with no assistant switched on.
- The row is marked (`.active`, `aria-current="true"`) while the column shows its talk: `pgAssistantPanel.shown()` and the document's event `pg-assistant-shown` (`{assistant, read}`), which also takes the dot. The channel's sync does not send the rows.
- The list of the main menu on any other panel screen opens the column in place too.

## Which roads open the column?
- `workspace.php?assistant=<tag>` (`CFG.assistant_talk`, `ws_talk_side_asked()`; an empty or unknown tag takes the first): the screen is drawn as without it (the pinned channel, else Today), the column opens beside it, the address loses the tag.
- A talk's channel id (`?channel=N`, the palette, a notice): `open()` in `workspace.js` asks `talkWith(id)` before it leaves the open channel; a talk begun since the page was loaded is known by the server's `ws_channel_detail()['assistant_talk']`.
- A search hit under "Assistants" (`ws_talk_side_search_hit()`), once the drawer has closed.
- "Ask the assistant" of a record's menu and a record dragged to the field: `record-drag-into-talk.md`.
- The Flows card over a channel: `workspace-flow-ai-start.md`. The bell's `#assistant`, the top bar's button: as on every screen.

## How wide is it beside the Workspace's own panels?
- Docked from 1200 px. While a discussion or Channel info is open and the centre would be under 400 px (`CENTER_LEAST`), it lies over the page: `bindColumn()` keeps `body.pg-assistant-over`; Escape then shuts it.
- Measured (2026-12-26, menu open): the docked centre is 304 px (discussion) or 296 px (Channel info) at 1200, 366 or 422 at 1366, 422 or 478 at 1440. Under 400 px the tabs' last item runs out, under 360 the writing box takes a second row.
- A task is a drawer over the page and the column; it changes no width.

## What differs from the column elsewhere?
- Its lines carry the place "Workspace" (`data-pg-assistant-place`), which names no screen: no about line. "Watch my screen" is there, without the filling of fields (`assistant-screen-workspace.md`). Lines of the panel and of the Workspace stand unfolded in one column (`rows()`).

## When is a talk read?
- `assistant_talk_open` (newest page) and an `assistant_talk_sync` that brings lines mark it read (`ws_talk_side_read()`).

Tests: `tests/workspace_assistant_talk_screen_test.php`. Related: docs/memory/workspace/direct-messages-screen.md, docs/memory/ui/assistant-panel-over-window.md
