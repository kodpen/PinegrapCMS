---
name: workspace-notification-places-steps-5
description: Plan workspace-notification-places, NP4 part one: which notification with no channel belongs to which tool cell, what a cell counts, the functions, how the cell is drawn
---

## Where is the plan?
- `workspace-notification-places.md`; boards N2 and N5 of the drawing. What reads these lines, where it breaks and the tests: `workspace-notification-places-steps-6.md`.

## NP4: which line belongs to which cell?
- Only a line with `channel_id` 0; a line with a channel keeps NP1's rule whatever its kind.
- New `ws_notice_tool_kinds()` in `includes/workspace/notify.php`: kind to cell key, `''` for the bell alone. The cell is the tool whose screen the line opens from the bell (`ws_inbox_describe()`).
- `tasks`: `assigned`, `completed`, `note`, `unblocked`, `task_note`, `task_reminder`, `task_overdue`, `task_assistant`, `calendar_refused`.
- `notes`: `note_shared`, `note_updated`, `note_answer`, `note_answer_ai`, `note_group_added`, `note_group_shared`.
- `flows`: `flow_finished`, `flow_shared`; `scheduled_failed` with no message, for a reader whose list of scheduled actions is the Flows screen (`ws_flows_scheduled()`).
- `wtables`: `wtable_shared`. `calendar`: `meeting_soon`. `my_calendar`: `plan_reminder`.
- `''`: every `mail_*` kind (e-mail is read in Communication › Incoming e-mail, which has its own count; the list has no cell for it), `scheduled_message`, and every other kind written with no channel.
- A cell the reader's list does not draw (its module off, `ws_nav_groups()`) counts nothing: that line stays in the bell alone.

## NP4: what does a cell count?
- Records, not lines, where the tool lists the record as a row: the tasks, the notes (a line that names one) and the flows (a `flow_finished` line whose run is known, `ws_inbox_flow_run()`) that hold an unread line. Two lines about one task count 1: the number is the rows NP5 marks.
- Lines, where a line names no such record: a note group shared, a flow shared, a run whose flow is gone, a table shared, a meeting soon, a plan reminder.

## NP4: which functions?
- `ws_notice_places()` (NP1) takes the cells drawn and answers `tools` (key to count) beside `channels` and `threads`; `sum` holds them too. Pure: its lines carry kind, the ids and, for a `flow_finished` line, its flow.
- `ws_notice_apply()` writes `notices` on each entry of the payload's `nav.tools`; the bootstrap and sync answers send `tool_notices` (key to count) with NP1's `notices`.
- `ws_notice_count()` counts the same in its one bounded query (`COUNT(DISTINCT …)` per cell with records), for the cells the reader's flags draw.

## NP4: how is a cell drawn? (board N5)
- `navCell()` in `workspace_side.js`: one badge at the tile's corner. With `notices` above zero it is the accent badge with that number, "99+" above 99.
- With none, the cell's own count as today: My Tasks' tasks due today or before, now in the quiet look (`.ws-side-cell-count` alone; the accent rule of `.ws-side-cell-due` leaves, so accent in the list means a notification). The cell's name says both when both are above zero: "My Tasks, 2 notifications, 3 due today or before" (NP3's word and `side_due`).
- `paintRowBadge()` sets the menu's count to the list's sum, cells included.
- New `PGWsSide.notices(key, count)`, as `PGWsSide.due()`: a tool's screen lowers its cell at once after it read something (NP5 calls it).

Related: docs/memory/plans/workspace-notification-places.md, docs/memory/plans/workspace-notification-places-steps-6.md, docs/memory/workspace/workspace-menu-tools.md
