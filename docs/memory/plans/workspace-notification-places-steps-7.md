---
name: workspace-notification-places-steps-7
description: Plan workspace-notification-places, NP5: the records a tool cell counts are found on its screen: My Tasks' group "With a notification", the unread dot on a task's and a flow's row
---

## Where is the plan?
- `workspace-notification-places.md`; board N6 of the drawing. The cells and what reads a line: `workspace-notification-places-steps-5.md`, `-steps-6.md` (NP4).

## NP5: why?
- A cell that says 2 must lead to two rows a person can open. A task given to a colleague and completed by them tells its creator, yet it is closed and not theirs: My Tasks lists it nowhere today.

## NP5: which records hold a notification?
- New `ws_notice_records($user_id)` in `includes/workspace/notify.php`: `tasks`, `notes`, `flows`, each the ids that hold an unread line NP4 counts (the same kinds and "no channel" rule, so the ids are as many as the cell says). One query, cached for the request.

## NP5: how is My Tasks put together? (board N6)
- Over the first due group, in List and in Board alike, a group "With a notification · N": drawn only when it holds a task, folded and unfolded like the due labels (`workspace/workspace-my-tasks-screen.md`), unfolded at first. N is the number on the Tasks cell.
- It lists every task of `tasks` the reader may see (`ws_can_see_task()`), whatever its state, its people, the view or the filters: the ordinary one-line row (`.pg-list-row.ws-mt-row`); a closed task shows its state where the Mark done circle stands.
- A row of such a task carries the look's unread dot (`.pg-unread-dot`, the one the Notes list draws) after its title, named "N notification(s)" (NP3's word) with the task's own unread lines; the title is heavier (`--pg-weight-title`). The same task keeps its place in its due group, with the dot; a Board card carries the dot after its title.
- Data: the answer of the action `ws_tasks` (`actions.php` 5615) gains `noticed`, the group's rows, and `notice` on each task row; `PGWsMyTasks.list()` in `workspace_my_tasks.js` draws the group.
- Opening a task (the drawer, `ws_task_get`) reads its lines: the row leaves the group, every dot of that task goes, and the screen calls `PGWsSide.notices('tasks', n)` (NP4) so the cell and the menu's count fall without a reload.
- The group empty: no heading and no empty text.

## NP5: the Flows list and the Notes list?
- `flowRow()` in `workspace_flow.js` (1735): a flow of `flows` carries the same dot after its name; the list's answer gains `notice` on a flow. Opening the flow reads its lines (`ws_notice_flow_read()`, NP4) and the list lowers the cell with `PGWsSide.notices('flows', n)`.
- The Notes list draws the dot today from the note's unread lines (`workspace.js` 30987, `unread` of `notes.php` 824). Check that a note in `notes` always has it and that opening it lowers the cell at once; change nothing else.
- Data and the two calendars get no mark: the screen's opening reads their lines (NP4).

## NP5: where does it break, and which test?
- A task of the group the reader may no longer see is not listed; its line is read as NP4 says, so N and the rows stay equal.
- A task in the group and in a due group, completed from one row: both rows change.
- The add line "Add a task…" stays over the first due group, under the new group.
- Red first: `ws_notice_records()` against the counts of `ws_notice_places()` for the same lines; `tests/workspace_my_tasks_test.php` (or the file that holds the list's tests) for the group's rows, its absence when empty and the dot; the flow row's dot.
- Screen check on a sandbox, 1,440 and 390 px, light and dark: a task given to the reader, one completed by another, a failed run; List and Board; each row opened; the dot, the group's number, the cell and the menu's count fall together.
- Memory in the same PR: `workspace/workspace-my-tasks-screen.md`, the Flows list's file.

Related: docs/memory/plans/workspace-notification-places.md, docs/memory/plans/workspace-notification-places-steps-6.md, docs/memory/workspace/workspace-my-tasks-screen.md
