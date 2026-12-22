---
name: workspace-my-tasks-noticed
description: My Tasks' group "With a notification · N" and the unread dot on a task's, a Board card's and a flow's row: ws_notice_records(), noticed and notice in the answers, what opening a row does
---

## Why?
- The My Tasks and Flows cells of the Workspace list count records (`workspace-menu-tools.md`): a cell that says 2 leads to two rows a person can open. A task given to a colleague and completed by them tells its creator, yet it is closed and not theirs: My Tasks listed it nowhere before. Built in NP5 of the notification-places plan.

## Which records hold a notification?
- `ws_notice_records($viewer)` in `includes/workspace/notice_places.php`: `tasks`, `notes`, `flows`, each id => that record's unread lines. One query (`ws_notice_tool_lines()`), kept for the request.
- It and the cell's count share pure `ws_notice_tool_sort()` (records, and the lines that name none), so the rows marked are as many as the cell says (`tests/workspace_notice_places_test.php`).
- `ws_notice_mark_rows($rows, $records)` writes `notice` (lines, 0 for none) on each row.

## How is the group put together?
- The `ws_tasks` action answers `noticed`: `ws_tasks_list()` with `scope` all, `status` all and `ids` (the new filter: these tasks alone), so `ws_can_see_task()` still decides; whatever the view, state or filters. A row names its agent channel over the List and the Board (`agentNames()` in `workspace.js`). Every task row and Board card carries `notice`.
- `PGWsMyTasks.noticed()` in `workspace_my_tasks.js` draws it in its own card (`.ws-mt-noticed`) over the list card and over the Board, so "Add a task…" stays under it, over the first date group. A `.pg-group-label` "With a notification · N" that folds like the date groups (key `noticed` in `ws-tasks-folded`), open at first. Empty: the card is hidden, no heading, no text.
- The pane is a `.pg-round` card, so on a phone its Mark done circles take the touch size and its rows line up with the list's.
- Its rows are the ordinary row; a closed task shows its state where the Mark done circle stands. A task stays in its date group too.

## What does the dot look like?
- The look's `.pg-unread-dot` after the title (`.ws-mt-dot`; the Board's `.ws-cb-dot`; the flow table's `.wsf-flow-dot`), named "N notification(s)" with the record's own lines (`mt_notices`, `fl_notices`). A task row with one has `is-noticed`: heavier title (`--pg-weight-title`).

## What does opening a row do?
- A task row or a Board card: `ws_task_get` reads its lines; once it answered, the drawer (`taskDrawer.open()`) calls `PGWsSide.notices('tasks', …)` and `PGWsMyTasks.read(id)`, which takes the row out of the group (the card with its last row) and every dot of that task off the screen. A task that fails to open keeps its dot and its row (#17641).
- Mark done from either row reloads the list, so both rows change; by keyboard the focus stays in the part it was pressed in. A row that leaves the group with the focus hands it on (`passFocus()`: the next row of the group, else the task's own row or card).
- A Board card loses its `.pg-unread-dot` alone: its column chip's dot is a `.ws-cb-dot` too.
- A flow: `ws_flow_list` sends `notice` on each flow (Workspace on); `ws_flow_get` reads its runs' lines (`ws_notice_flow_read()`) and the list's entry loses `notice`.
- The Notes list keeps its own dot (`unread` from `ws_note_news_map()`); a test holds `ws_note_inbox_kinds()` equal to the Notes kinds that name a note.
- A task the reader may no longer see is not listed; its line goes with `ws_inbox_reach_lost()`.
