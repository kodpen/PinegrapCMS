---
name: workspace-task-fields
description: A channel's own task fields (BD10a): tables, limits, fixed type, values on the task's path, API routes, workspace.task.fields_changed, templates, export; screens: workspace-task-fields-screens.md
---

## What is a task field, and where is it kept?
- A field a channel defines for its tasks ("Budget", "Stage"), of one of the workflow tables' simple types (`ws_task_field_types()`): text, number, money, date, person, status, checkbox. The others stay with the tables.
- Table `ws_channel_task_fields` (step 11.0.317), shaped as `ws_wtable_columns` with `channel_id` for `table_id`. `options` is the column options JSON; "On the card" is its key `card`, no column.
- Values: `ws_tasks.fields` MEDIUMTEXT, one JSON object by field id; NULL when none. Owner approved both (`workflow/decisions-made-workspace-62.md`).

## Which rules hold?
- `WS_TASK_FIELDS_MAX` (50) fields a channel (409 `limit_reached`), any number of them "On the card"; a name unique in the channel, case not counted (409 `name_taken`). Pure core: `ws_task_field_rules()`.
- A field made without `on_card` starts on the card at every door (window, API, MCP, a template's row); a field that is there keeps its switch.
- The type is chosen once: a change naming another type is 422 `type_fixed`. Options sent on a change are laid over the field's, then checked by `ws_wtable_column_options_check()` (called, never copied).
- "Choices" never gives a new choice a key the tasks hold (`ws_task_field_held_values()`).
- A value is checked by `ws_wtable_cell_check()` as a column of the type, a newly given person by `ws_wtable_person_cells_refusal()` (team only); empty or an unticked checkbox clears it (`ws_task_field_values_rules()`).

## Who may do what?
- Fields are added, changed, moved and deleted by who may change the channel's settings (`ws_can_manage_channel()`), in `ws_task_field_write_check()` / `ws_task_field_write()`.
- Values are written by whoever may change the task, on its own write path: `fields` in the data of `ws_task_update_check()` (checked against the channel the task stands in after the change), written by `ws_task_update()` through `ws_task_fields_write()`. The write bumps `updated_at` and announces the event; two writes at once: `task-fields-cards-hunt.md`.
- On the screens (`workspace-task-fields-screens.md`): the window's panel actions `ws_task_fields`, `ws_task_field_save`, `_move`, `_delete` call `ws_task_field_write()`; a drawer row's `ws_task_field_value` calls `ws_task_update()`.

## What happens to a deleted field or a moved task?
- Their values are left out on read (`ws_task_field_values_kept()`: only keys of the task's current channel's fields) and dropped at the task's next write of fields. Nothing sweeps.

## Where do they show?
- `fields` (object by field id) on `ws_task_brief()` and the API's `WorkspaceTask`; the card parts beside it: `workspace-task-fields-card-parts.md`.
- Routes (`api_task_fields.php`, all MCP tools, writes with `dry_run`): `GET|POST /workspace/channels/{id}/task-fields`, `POST|PATCH …/task-fields/{field_id}`, `POST …/{field_id}/move` (up, down), `POST …/{field_id}/delete` (dry run's detail `tasks`: how many hold a value). `fields` is a body object on `POST|PATCH /workspace/tasks/{id}` only, not on create.
- Webhook `workspace.task.fields_changed` (`tasks:read`): the task payload with `fields` (values now) and `changed` (field ids). A `pg_announce()` only, no `ws_event()`.
- A flow's condition compares a field where its start names the channel (`workspace-flows-condition-task-fields.md`).
- Channel templates keep the definitions in `body.fields` (`ws_task_fields_template_clean()`, a field breaking a rule left out); applied only to a channel with no fields yet, on the terms of board columns.
- Channel export: a task's line ends with "name: value" parts (`ws_channel_export_task_fields()`, `ws_task_field_value_text()`; a date as the site writes one since BD10b).

Related: docs/memory/workspace/workspace-task-fields-screens.md, docs/memory/workspace/workspace-task-labels.md, docs/memory/workspace/workflow-tables.md
