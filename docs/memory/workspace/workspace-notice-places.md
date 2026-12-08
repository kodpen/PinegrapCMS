---
name: workspace-notice-places
description: Where a Workspace notification counts in the main menu's Workspace list: its channel or discussion row, or a tools dock cell (My Tasks, Notes, Flows, Data); the menu's count; what is not counted
---

## What is the rule?
- No "Notifications" row (the owner's decision of 2026-11-29: `workflow/decisions-made-workspace-53.md`); a number the list or the menu shows has a place that explains it and goes when that place is opened. Accent in the list means a notification; a place's own count (unread messages, tasks due) is quiet.
- The bell is unchanged: it and `ws_inbox_unread_count()` (Today) count every line. API `inbox_unread`: `api/api-inbox-direct-reach.md`. `?view=home&inbox=1` opens the bell.
- What reads a line: `workspace-notice-places-reads.md`.

## Which line counts on which row?
- A line with `channel_id` above zero: on that channel's row, or the discussion's row when the channel is a discussion. `ws_notice_lines($user_id)` reads them in one grouped query.
- A discussion "My discussions" does not list (closed, past 50, reader not in it) gets its own row while its line stands (`ws_notice_thread_rows()`, `ws_notice_thread_order()`, #12828; the architect's answer to the hunt's question, `workflow/bug-hunt-areas-workspace-notice-counts.md`), when its parent is a channel row and it is not archived. A non-member's row (`mine` false, `can_join`) is staff-only; opening it joins first (`threadGo()`). Its parent counts only its own lines.
- Before #12828 it counted on the parent: gone on opening it, back on the next sync.

## Which line counts on which cell?
- A line with no channel: on the cell of the tool its bell row opens, by kind (`ws_notice_tool_kinds()`; cell keys in `ws_notice_tool_cells()`): `tasks`, `notes`, `flows`, `wtables` (Data), `calendar` (Work Calendar), `my_calendar`. `scheduled_failed` goes on Flows only where Flows lists the reader's scheduled actions.
- Records, not lines: a task, a note that still exists, the flow of a known `flow_finished` run count 1 however many lines; every other line counts 1. The records are found on their screens (`workspace-my-tasks-noticed.md`).
- A cell the reader's list does not draw (`ws_nav_groups()`) counts nothing.

## What is not counted?
- `ws_notice_tool_kinds()` gives `''` (bell alone) to every `mail_*` kind, `scheduled_message` and any other channel-less kind with no tool: not in the list, not in the menu's count. A kind `ws_notify()` writes and the map lacks fails `tests/workspace_notice_places_test.php`.
- A channel line whose channel is archived, a mailbox room, or private without the reader (the rule of `ws_channels_for()`).

## Which functions place them?
- `includes/workspace/notice_places.php` (loaded by `bootstrap.php`; the menu's slot 23 loads it alone, so the kinds live there, not in `notify.php`). `ws_notice_places()` is pure: `channels`, `threads`, `tools` and `sum`, only what was placed.
- `ws_notice_apply($viewer, $channels, $threads, $tools)` puts `notices` on every row and `nav.tools` cell (0 when none), adds the discussion rows, gives `tool_notices` and the sum, with one extra query for the discussions not listed.
- `ws_side_payload()` sends `notices` (the sum); `ws_bootstrap` and `ws_sync` carry `notices`, `channels`, `threads`, `tool_notices` (`null` in a `lean` bootstrap).

## What is the menu's Workspace count?
- `output_menu()` slot 23: `ws_notice_count($user_id, $viewer)` (one bounded `SELECT`, static cache, `ws_notice_tool_count_sql()` for the cells) plus `ws_direct_unread_count()` and the chat's unread conversations; no list query off a Workspace screen (`tests/workspace_side_test.php`).
- With the list loaded, `paintRowBadge()` sets the list's sum (rows, cells, direct messages, chat). Where the two differ the list wins: a listed discussion whose parent the list does not draw counts there only.

Related: docs/memory/workspace/workspace-notice-places-reads.md, docs/memory/workspace/workspace-menu-rows.md, docs/memory/workspace/workspace-menu-tools.md, docs/memory/ui/notifications-one-inbox.md
