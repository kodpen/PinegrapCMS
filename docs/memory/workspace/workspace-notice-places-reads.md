---
name: workspace-notice-places-reads
description: What reads a Workspace notification so its count on a channel or discussion row or a tools dock cell falls: the place, record or tool screen opened, the bell; counts repainted without a reload
---

## What reads a channel's or a discussion's line?
- Opening it, member or not: `ws_channel_notices_read()` (`channels.php`, called by `ws_channel_mark_read()` and, with no membership row, by the channel's page and the sync with `read`) reads every kind but `call` (`calls-notification.md`) with `message_id` 0 or up to the message shown, reminders too (#12562). The condition is the pure `ws_channel_notices_condition()` (`tests/workspace_channel_read_test.php`).
- Architect (2026-11-29): a notification is done once the reader has opened its place; the thing asked for (an acknowledgement, an approval) stays open on its message. So a writer gives a line a message of the same channel.
- "Mark all as read" (`ws_read_all()`) takes every channel holding an unread line of the reader too, joined or not (`workspace-menu-unread.md`).

## What reads a cell's line?
- The count falls when the record is opened or the line is read in the bell, not when the tool is opened (the owner's poll 272, `workflow/decisions-made-workspace-53.md`).
- A task: `ws_task_get` and the API's GET of one task (`ws_inbox_mark_task_read()`); every way a task opens goes through `ws_task_get`. A note: `ws_note_get` with `seen`. A flow: `ws_flow_get` and the API's GET of one flow from the person's team devices session only (`ws_notice_flow_read()`, its `flow_finished` lines; `workspace-flows-api-supervising.md`). Other API reads read nothing.
- A line that names no record the tool lists is read by opening the tool's screen, else its count would never fall (`decisions-made-workspace-53.md`): `ws_notice_tool_read($viewer, $key)`, kinds in `ws_notice_tool_read_kinds()` ('always', and 'gone' for a line whose note or run is gone).
- Called on the screen's first load only, never a poll or a sync: the flow list (not the composer's runnable list), `ws_notes` with `screen=1`, `ws_calendar`, `ws_my_calendar`, `workspace_wtables.php`. My Tasks' screen reads nothing.
- Every read goes through `ws_inbox_mark_read()` or `ws_bell_sync_read()`, so the bell row is read with it.

## How do the counts fall without a reload?
- A screen's answer carries `ws_notice_cell_answer()`: `cell_notices` and `menu_notices`. It calls `PGWsSide.notices(key, cell, menu)` (`setCellNotices()`): the cell, the list's sum and the menu row fall.
- On workspace.php the list draws the channel screen's data: the new sum goes back through its `notices` hook into `BOOT.notices`, or the next draw repainted the old sum (#12783, `tests/workspace_side_cell_notices_test.php`).
- A channel or discussion opened in place has its `notices` set to 0 at once; the next sync brings the server's figures.
- A bell read or delete answers `notices` (`pg_notification_notice_count()`) and `menu_notices` (`pg_notification_menu_count()`); `PGWsSide.notices(count, menu)` (`setNotices()`) paints the row and asks a drawn list again.
- `menu_notices` is the menu row's whole count (`ws_notice_menu_count()`: `ws_notice_count()` plus `ws_notice_row_rest()`, direct messages and chat). On a page whose list is not loaded the row is painted from it alone; before #12783 it was the notifications alone, and the direct messages and chat dropped out until a reload.

## And a discussion the reader is not in?
- Staff open its line from the list's row or the bell, joining first; the bell no longer marks it read unseen (`workspace-notice-bell-join.md`).

## What is never read here?
- A line the reader may no longer see: `ws_inbox_reach_lost()` reads it when a channel's reach goes, `ws_inbox_task_reach_lost()` when a task's does, else the bell's Mark all as read; the cell checks nothing. A note the reader lost stays counted until read in the bell.

Related: docs/memory/workspace/workspace-notice-places.md, docs/memory/ui/notifications-one-inbox.md, docs/memory/workspace/workspace-my-tasks-noticed.md
