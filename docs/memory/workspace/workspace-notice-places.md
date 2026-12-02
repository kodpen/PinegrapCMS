---
name: workspace-notice-places
description: Where a Workspace notification counts in the main menu's list: a channel or discussion row (an unlisted discussion gets its own), or a tools dock cell; what reads a cell's line
---

## Which functions count notifications by place?
- `includes/workspace/notice_places.php` (loaded by `bootstrap.php`). `ws_notice_lines($user_id)`: one grouped read of the reader's unread `ws_inbox` lines with `channel_id > 0`, channel id to count.
- `ws_notice_places($lines, $channels, $threads, $parents, $tools, $cells)` is pure: a line of a channel row counts there, of a discussion row there; a line with no channel on its tool cell (below). `sum` is only what was placed.
- `ws_notice_apply($viewer, $channels, $threads, $tools)` puts `notices` on every row and every `nav.tools` cell (0 when none) and gives `tool_notices` and the sum.
- `ws_notice_count($user_id, $viewer)` (static cache): one `SELECT` for a page that draws no list, the channel lines plus the cells' (`ws_notice_tool_count_sql()`). A channel line counts by the rule of `ws_channels_for()`.

## Where does a discussion outside "My discussions" count?
- On its own row: one with an unread line that `ws_threads_for()` does not give (closed, past 50, reader not in it) is added to `threads` by `ws_notice_apply()` (`ws_notice_thread_rows()`, `unread` 0, `ws_notice_thread_order()`) when its parent is a channel row and it is not archived. A non-member's row (`mine` false, `can_join`) is staff-only: opening it joins first (`threadGo()`), from the list or `?thread=`.
- The parent counts only its own lines. Opening the discussion reads its lines; the next sync drops the row. `ws_notice_count()`'s total is unchanged.
- Before PR #PRNUM it counted on the parent: gone on opening it, back on the next sync.

## Which cell takes a line with no channel?
- `ws_notice_tool_kinds()` maps every kind `ws_notify()` writes to a cell key or `''` (bell alone: `mail_*`, `scheduled_message`, …). It lives in `notice_places.php`, not `notify.php`: the menu's slot loads only that file. A kind placed nowhere fails `tests/workspace_notice_places_test.php`.
- `scheduled_failed` goes on Flows only where Flows lists the reader's scheduled actions (`ws_flows_scheduled()`'s rule). A cell the list does not draw counts nothing.
- Records, not lines: a task (`task_id`), a note that still exists, the flow of a known `flow_finished` run count 1 however many lines; every other line counts 1.

## What reads a cell's line?
- The record opened: `ws_task_get` and the API's GET of one task (`ws_inbox_mark_task_read()`); `ws_note_get` with `seen`; `ws_flow_get` and the API's GET of one flow (`ws_notice_flow_read()`). The assistant's API reads read nothing.
- The cell's screen opened, for a line that names no record (`ws_notice_tool_read($viewer, $key)`, kinds in `ws_notice_tool_read_kinds()`): the flow list (not the composer's runnable list), `ws_notes` with `screen=1` (the first load, never the 30 s poll), `ws_calendar`, `ws_my_calendar`, `workspace_wtables.php`. A line whose note or run is gone is read there too. My Tasks' screen reads nothing.
- Each answer carries `cell_notices`; the screen calls `PGWsSide.notices(key, count)`, which lowers the cell, the sum and the menu row. Every read goes through `ws_inbox_mark_read()`, so the bell follows.

## Where is `notices` sent?
- `ws_side_payload()`: `notices` is the sum; channel, discussion and `nav.tools` entries carry `notices`. `ws_bootstrap` and `ws_sync` carry `notices`, `channels`, `threads`, `tool_notices`; a `lean` bootstrap gives `null`.

## Which edge cases differ?
- A listed discussion whose parent the list does not draw counts in the list, not in `ws_notice_count()`.
- A note the reader lost access to stays counted until its line is read in the bell.
- `tests/workspace_mail_room_hidden_test.php` lists `ws_notice_count` as a `ws_channels` reader that leaves the room out.

Related: docs/memory/workspace/workspace-menu-tools.md, docs/memory/ui/notifications-one-inbox.md
