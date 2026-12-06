---
name: workspace-board-columns
description: A channel's own Board columns (code stage, ws_channel_stages, ws_tasks.stage_id) over the five task statuses: the task's column, the column rules, workspace.task.column_changed
---

## What is a board column?
- A named place of one channel's Board tab, tied to one of the five statuses of `ws_task_statuses()`. On screen "column" ("sütun"), in code `stage`; module `includes/workspace/channel_stages.php` (step BD1, PR #13173; the rules every board part keeps: `workspace-board-design-rules.md`).
- "To do", "In progress", "Waiting" and "Done" may each hold several columns; "Cancelled" keeps one, renamed and recoloured at most (`workflow/decisions-made-workspace-55.md`).
- A channel that made none has no rows: `ws_channel_stages_view()` gives the five statuses as columns with id 0, and the first change (`ws_channel_stages_ensure()`) writes those five rows before itself. A channel without a board (`ws_channel_board_available()`: a discussion, a guest room) has no columns.

## Where is it kept?
- Table `ws_channel_stages` (upgrade 11.0.303): `name` (60), `status` VARCHAR(12), `position`, `tone` (one of the eight of `ws_channel_stage_tones()`), `work_limit` (0 none). Column `ws_tasks.stage_id`, 0 = the first column of the task's status. Readiness: `ws_channel_stages_ready()`.
- At most `WS_CHANNEL_STAGES_MAX` (12) columns a channel; a work limit up to `WS_CHANNEL_STAGE_LIMIT_MAX`.

## Which column is a task in?
- `ws_channel_stage_of_task()`: its own `stage_id` while that column exists and stands for the task's status, else the first column of its status. So a deleted column or a status set elsewhere needs no row rewrite.
- A status set anywhere but a column (My Tasks, a flow, the API, the calendar) goes through `ws_task_set_status($viewer, $task, $status, $stage_id = 0)`, which writes `stage_id` 0: the first column of that status.
- `ws_task_set_stage()` puts a task in a column: another status goes through `ws_task_set_status()` (its refusals, bell lines and `workspace.task.status_changed` stay); a move inside one status only writes `stage_id`. A task moved to another channel (`ws_task_update()`) gets `stage_id` 0.

## Which rules do the writes keep?
- Who manages the channel (`ws_can_manage_channel()`) adds, renames, recolours, limits, moves and deletes; whoever may change the task puts it in a column. No new right column.
- A new column goes after the last column of its status (`ws_channel_stage_insert_at()`). A column is referred to by id, or by a status key for that status's first column, which is how a board with no rows names one.
- A "Done" or "Cancelled" column takes no work limit (`ws_channel_stage_takes_limit()`); a column's status never changes.
- A deleted column hands its tasks to the nearest column of its status on its left, else on its right (`ws_channel_stage_heir()`); the last column of a status cannot be deleted. Its tasks keep their status, so no event is sent.

## What do the API and events carry?
- `ws_task_brief()` and every task event (`ws_task_event_payload()`) carry `stage_id` (0 when the channel made none) and `stage_name` (null then); `ws_task_detail()` adds `stages`, the board's columns for the drawer.
- `workspace.task.column_changed` (scope `tasks:read`, with `channel_id`, `previous_stage_id`, `previous_stage_name`) is sent by `ws_task_stage_announce()` whenever the column a task stands in changes on a channel with its own columns, a status change included. It goes to `ws_event()` too; its Flows start filter comes with BD3.

- Where a task shows its column outside the board (drawer, rows, cards): `workspace-board-columns-places.md`.

Related: docs/memory/workspace/workspace-board-design-rules.md, docs/memory/workspace/workspace-channel-board-tab.md, docs/memory/workspace/workspace-flows-parity-test.md
