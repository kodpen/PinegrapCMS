---
name: notice-places-hunt
description: Bug hunt of where Workspace notifications count in the main menu's Workspace list (2026-12-19): a concluded discussion's line stuck on its parent's row; what read clean, what was left
---

## What was fixed?
- A discussion with no row of its own still counted its unread lines on its parent channel's row and in the menu's Workspace count: one concluded (closing sets its `archived_at`), or one the reader is not in and may not join (not staff). Opening the parent reads only the parent's own lines (`ws_channel_notices_condition()`), so the number never fell; only the bell cleared it.
- Such a discussion is now no place at all, as an archived channel is: `ws_notice_apply()` takes the parents from `ws_notice_thread_parents()` (open, and the reader is in it or is staff), and `ws_notice_count()` reads its count from `ws_notice_channel_count_sql()`, which adds `c.archived_at = 0` and, for non-staff, membership of the discussion. The bell still shows the line.
- The bell hid a staff line of a joinable discussion and marked it read unseen; fixed by the architect's decision of 2026-12-19 (`workspace-notice-bell-join.md`).
- PR #16803. Tests: `tests/workspace_notice_thread_rows_test.php`, red first.

## What read clean?
- Channel rows: the menu's count and the list take the same channels as `ws_channels_for()` (not archived, no mailbox room, direct or assistant talk, public or joined); a left public channel stays a row and opening it reads its lines.
- Tools dock cells: the list's cells and the menu's `ws_notice_cells()` give the same keys; tasks are never deleted (no row in `ws_tasks` is), a deleted note's lines go with `ws_inbox_delete()`, a binned or gone flow's `flow_finished` lines count one by one and are read by opening Flows. `ws_scheduled_notices` has `inbox_id` as its key, so its join never counts a line twice.
- The pure sort (`ws_notice_tool_sort()`) and the menu's SQL (`ws_notice_tool_count_sql()`) count records and plain lines alike.
- Cost: the menu's count is one query, cached for the request; the list adds one read of discussions only when a line names one it does not hold.

## What was left?
- A `call` line in a channel of two that is not a direct message counts on the channel's row, and opening the channel does not read it (`calls-notification.md`); a missed call stays counted there until Accept, Decline or the bell.
- A followed discussion of a direct message is counted on its row by the list, not by the menu's count on a page without the list (the menu leaves direct messages' places out); not met in use.

Related: docs/memory/workspace/workspace-notice-places.md, docs/memory/workspace/workspace-notice-places-reads.md, docs/memory/workspace/unread-counts-hunt.md
