---
name: workspace-board-columns-api
description: A channel's own board columns in the API and MCP (routes, stage on WorkspaceTask, dry runs) and in channel templates (columns in body, a task's "To do" column); BD3's second PR
---
## Which routes read and write the columns?
- `includes/workspace/api_stages.php` (`ws_stage_api_routes()`), BD3 second PR. Paths say "columns", code says `stage`. MCP tools come from the same rows (`workspace_channels_columns_*`, `workspace_tasks_column_set`).
- `GET /workspace/channels/{id}/columns`: the board's columns, `WorkspaceBoardColumn` (`own` false and id 0 for the five a board that made none draws). `POST …/columns` adds, `POST|PATCH …/columns/{column}` renames, recolours, sets `work_limit`, `…/move` takes `direction` left or right, `…/delete` hands the tasks on. `{column}` is an id or a status key, as the panel's `stage`.
- Each write calls the panel's `*_check()` of `channel_stages.php`, then `api_dry_run_stop()`. Refusals: no manage right 403, no board 404, before upgrade 11.0.303 503, else 422 naming the field (`ws_api_stage_refuse()`).
- `POST /workspace/tasks/{id}/column` (`tasks:write`) is the drop: `ws_task_set_stage()`, so another status goes through `ws_task_set_status()`; a status refused is 403, an unknown column 422 on `column`.

## What does a task carry?
- `stage` on `WorkspaceTask`: id, name, status, tone of its column (`ws_api_task_stage_present()`), null when the channel made no column of its own. Events keep `stage_id` / `stage_name`; `workspace.task.column_changed` is BD1's.

## How do channel templates carry columns?
- `body.columns`: name, status, tone, work_limit (`ws_template_columns_clean()`), whole or not at all: every status needs a column, "Cancelled" one, at most 12; else dropped. A task's `column` is the place of a "To do" column (`ws_template_task_column()`), since a template's tasks start to do.
- "Template from channel" copies the board's own columns and each open task's "To do" column. Applying writes the columns only on a board that made none, for who may manage the channel or a channel made from it a moment ago (`ws_template_apply_columns()`); a task goes to the channel's "To do" column of the same name (`ws_template_task_stage_id()`), else the first, with no event.
- The template screen lists them in a "Board columns" card, read only (`ws_template_columns_rows()`, `workspace-board-columns-flows.md`); its script sends `columns` back as it came.
