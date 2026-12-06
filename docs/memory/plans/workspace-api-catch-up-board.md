---
name: workspace-api-catch-up-board
description: Plan workspace-api-catch-up, the board chain GB1 to GB7: the board read's card and column, checklist items, task events, list filters, cover and files, Duplicate, the Trello import
---

## GB1: the board read
- `GET /workspace/channels/{id}/board` (`api_channel_reads.php`) answers the card and column of before the board's new parts. A column gains `stage` (id, status, tone, `work_limit`) and its count; a card gains `stage_id`, `labels`, `cover`, `files_count`, the "On the card" field line, steps progress, `start_date`, `blocked_by`, `notes_count`, `parent`. The handler passes `label` and `figure` as the panel does and answers the figures. The route's text names four groupings.

## GB2: the checklist
- Only `checklist_done` and `checklist_total` are answered; ticks live in `ws_task_checks`. `WorkspaceTaskDetail` gains `items[]` (text, ticked, by whom, the sub-task an item became); `POST /workspace/tasks/{id}/check` ticks or unticks, `POST …/items` adds one. New `api_task_checklist.php`.

## GB3: events and stale signals
- `workspace.task.updated` with `changed[]` for title, description, dates, priority, channel, `blocked_by`, cover and ticks; `parent` and `start_date` in every task payload.
- `workspace.board.changed` when a column, a label or a task field is made, changed, moved or removed; the same folded into `ws_channel_board_stamp()` for the sync.
- A deleted column moves its tasks without touching `updated_at`: it touches them.
- The Trello import announces three events a card; a bulk import announces none (`api/README.md`).

## GB4: the list and the create
- `GET /workspace/tasks`: `label`, `column`, `search`, `priority`, `parent`, `from`, `to`; a cursor, as `has_more` is always false and 250 is the most. `workspace.tasks.create` takes `column`, `labels`, `fields`.

## GB5: cover, files, Duplicate
- `POST /workspace/tasks/{id}/cover` sets or clears it (`ws_task_cover_set()`). `files` become objects: id, name, kind, size, `message_id`, the address a token can fetch. `POST /workspace/tasks/{id}/duplicate` with `dry_run`, through `ws_task_duplicate_defaults()`.

## GB6: the small ones
- Timer start and stop; a task note changed and deleted; `task_id` on the approvals list and a waiting approval named on the task; the update calls `ws_recurrence_moved()` when a repeating task moves.

## GB7: the Trello import
- The panel's import runs over several requests (stage, begin, batch, finish in `workspace_board_import.php`), which kept it off the API (`api/api-panel-coverage.md`). 
- Two routes over the same functions: `POST /workspace/board-imports` takes the board's JSON export and answers the preview and an import id; `POST /workspace/board-imports/{id}/run` does one batch a call and answers what is left, until done. `'mcp' => false`: the export is too large for a tool call. The members are matched in the first call's body.

## What is already there?
- Columns with their work limit, labels, task fields and their values, sub-tasks, dates and dependencies, the board's share link: routes and MCP tools, checked in the code.

Related: docs/memory/plans/workspace-api-catch-up.md, docs/memory/workspace/workspace-board-overview.md
