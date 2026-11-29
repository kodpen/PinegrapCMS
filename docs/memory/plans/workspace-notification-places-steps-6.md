---
name: workspace-notification-places-steps-6
description: Plan workspace-notification-places, NP4 part two: what reads a tool cell's notifications (the record opened, or the tool's screen for a line with no record), where it breaks, tests, screen check
---

## Where is the plan?
- `workspace-notification-places.md`; which line belongs to which cell and how the cell is drawn: `workspace-notification-places-steps-5.md`.

## NP4: what reads a line?
- Owner (2026-11-29, poll 272): the count falls when the record is opened or the line is read in the bell, not when the tool is opened.
- A task: `ws_task_get` reads its lines today (`ws_inbox_mark_task_read()`, `actions.php` 5145). Check every way a task opens (the drawer in My Tasks, on the board, in a channel, `?task=`, the API's read of one task) and bring a missing one through it.
- A note: `ws_note_mark_seen()` (`actions.php` 1614) reads the kinds of `ws_note_inbox_kinds()`; all the `notes` kinds that name a note must be in it.
- A flow: new `ws_notice_flow_read($user_id, $flow_id)` reads the reader's unread `flow_finished` lines whose run is of that flow (the join of `ws_inbox_flow_run()`); called by `ws_flow_get` (`actions.php` 816) when the flow is opened on the canvas, and by the API's read of one flow.
- Architect (2026-11-29): a line that names no record the tool lists is read by opening the tool's screen, which shows the thing itself (the shared item, the day); else its count would never fall.
- New `ws_notice_tool_read($user_id, $key)` reads those lines of one cell: `notes` a `note_group_shared` line and a line whose note is gone; `flows` a `flow_shared` and a `scheduled_failed` line and a `flow_finished` line whose run or flow is gone; `wtables`, `calendar` and `my_calendar` every line of theirs.
- It is called where the reader opens the screen: the action that loads the screen's first data, the one its page and the list's in-place open both call. Never from a poll, a sync or the menu's own request.
- Every read here ends in `ws_bell_sync_read()`, as the two today do, so the bell's row is read with it.

## NP4: where does it break?
- A line about a task the reader may no longer see: `ws_inbox_reach_lost()` reads those when the reach goes, the bell's listing the rest (`ws_inbox_visible_rows()`). The cell does no check of its own.
- A cell switched off after a line was written: the line leaves the count.
- The menu's count on a page that is not a Workspace screen (`ws_notice_count()`) and the list's sum must be the same number for the same lines: both read `ws_notice_tool_kinds()`.
- A new kind written by `ws_notify()` and placed nowhere: the test below fails.

## NP4: which tests, red first?
- `tests/workspace_notice_places_test.php`: a line with no channel on its cell; two lines of one task count 1; a `flow_finished` line with and without its flow; a cell not drawn; a `mail_*` line nowhere; `sum` with cells.
- The same file reads every kind `ws_notify()` is called with under `pinegrap/` and fails for one that is not a key of `ws_notice_tool_kinds()`.
- `tests/workspace_side_test.php`: `notices` on the `nav.tools` entries, the cell's badge and name in the three states of board N5, the quiet due count.
- The kinds `ws_notice_tool_read()` reads for each key, as a pure list (`ws_notice_tool_read_kinds($key)`), and that the SQL of `ws_notice_count()` names the same kinds.

## NP4: screen check and memory?
- A sandbox with the Workspace on, 1,440 and 390 px, light and dark: seed a task given, a task completed by another, a note and a note group shared, a failed run, a flow and a table shared, a meeting soon, a plan reminder. Each cell shows its count, the menu the sum; each goes as board N5's table says and by the bell.
- Memory in the same PR: `workspace/workspace-menu-tools.md` (the count on a cell; its lines on an E-mails cell are stale, the list has none), `ui/notifications-one-inbox.md`.

Related: docs/memory/plans/workspace-notification-places.md, docs/memory/plans/workspace-notification-places-steps-5.md, docs/memory/ui/notifications-one-inbox.md
