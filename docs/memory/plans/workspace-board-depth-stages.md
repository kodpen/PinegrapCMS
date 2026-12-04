---
name: workspace-board-depth-stages
description: Plan workspace-board-depth: a channel's own board columns (code name stage) over the five task statuses: table and column, the rules of column and status, what BD1, BD2, BD3 change
---

## What is a column?
- On screen "column" ("sütun"), in code `stage`: a named place of one channel's board, tied to one of the five statuses. Several columns may share "To do", "In progress", "Waiting" or "Done"; "Cancelled" has one, renamed and recoloured at most (owner, 2026-12-04, `workflow/decisions-made-workspace-55.md`).
- A channel that made none has no rows: the board draws the five statuses as today (`ws_channel_board_groupings()`, "By status"). The first change writes the channel's five rows, then the change.

## Which schema is it? (approved by the owner, 2026-12-04)
- Table `ws_channel_stages`: `id`, `channel_id`, `name` (60), `status` VARCHAR(12), `position`, `tone` VARCHAR(12), `work_limit` SMALLINT (0 none), `created_by`, `created_at`, `updated_at`; `KEY idx_channel (channel_id, position)`. No ENUM, no foreign key, as the workflow tables.
- Column `ws_tasks.stage_id` INT UNSIGNED DEFAULT 0. 0 reads as the first column of the task's status in its channel.
- At most 12 columns a channel (a constant; the board's width on a laptop).

## Which rules hold? (pure functions, tested)
- A task put in a column takes the column's status through `ws_task_set_status_check()` and `ws_task_set_status()`: one door, so refusals, the bell lines and `workspace.task.status_changed` stay as they are.
- A status set anywhere else (My Tasks, a flow, the API, the calendar) puts the task in the first column of that status. A move inside one status changes no status and sends no status event.
- A new event `workspace.task.column_changed` with `channel_id`, the old and the new column; `ws_task_event_payload()` carries `stage_id` and `stage_name` on every task event.
- A deleted column hands its tasks to the first column left of its status; the last column of a status cannot be deleted.
- Every "Done" column is done: a drop in one sets the status `done`. Each keeps its own "n finished earlier" line and takes no work limit; the four figures count by status.
- A task whose channel has no board (a discussion, a guest room) keeps `stage_id` 0.

## What does BD1 change?
- The upgrade step, a module `includes/workspace/channel_stages.php` with the reads and the pure rules, `ws_task_brief()` and `ws_task_detail()` giving the column, the event and its parity line. No screen. Tests `tests/workspace_channel_stages_test.php`.

## What does BD2 change?
- The Board tab (`workspace_board_channel.js`, `channel_board.php`): "By status" draws the channel's columns; a drop writes the column; the dashed drop place says "Drop here: goes to “name”". Column menu and "Add a column": `workspace-board-depth-screens.md`.
- The work limit: the head's count reads "7/5" in amber over the limit; nothing is refused.
- "By person" and "By date" are unchanged. The four figures count as today.

## What does BD3 change? (two PRs: screens, then routes and flows)
- First PR: the task drawer's status control lists the columns under their status; List view, My Tasks' row and card and the channel's task card show the column's name where it differs from the status's; `/task` puts a task in the first column.
- Second PR: `stage` on `WorkspaceTask`, routes to read and write a channel's columns (`dry_run`), the MCP tools, webhooks; Flows: a column field on the "Task" and "Open a task without waiting" boxes, a start filter "comes to the column"; the board rule line under a column's head by column; channel templates and "template from channel" carry the columns in `body` (no schema).
