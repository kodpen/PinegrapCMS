---
name: workspace-board-depth-fields
description: Plan workspace-board-depth, a channel's own task fields: BD10a (schema, model, API), BD10b (drawer rows, the "Task fields" window, the card's line), BD10c (a Flows condition)
---

## What is built, and on whose word?
- Owner (2026-12-06, `workflow/decisions-made-workspace-62.md`): built in 2026.11.0; table `ws_channel_task_fields` and column `ws_tasks.fields` are approved. A table or column not named there is asked anew.
- A channel defines up to 10 fields for its tasks from the simple types of `ws_wtable_column_types()`: text, number, money, date, person, status, checkbox. Formula, lookup, rollup, list and links stay with workflow tables.
- The workflow tables' cell validators, drawings and editors are called, never copied.

## What does BD10a build (schema, model, API)?
- One schema step: `ws_channel_task_fields` shaped as `ws_wtable_columns` with `channel_id` for `table_id` (id, name, type, options, position, created_at; `KEY (channel_id, position)`), and `ws_tasks.fields` MEDIUMTEXT NULL, a JSON object by field id as a row's `cells`. "On the card" is a key of `options`, no column.
- A new module `includes/workspace/task_fields.php`: the list, add, rename, choices, order, delete; the type is chosen once; the eleventh field and a third "On the card" are refused with their reason.
- A value is written on the task's own write path (revision, audit, who may change the task). Fields are defined by who may change the channel's settings.
- A deleted field's values, and a moved task's values of its old channel, are left out on read and dropped at the task's next write; nothing sweeps.
- API and MCP: the channel's field routes, `fields` on a task's read and write, the event `workspace.task.fields_changed`. Channel templates carry the definitions; the channel export writes "name: value" on a task's line.
- Tests: the limit, the fixed type, each type's validator, a deleted field, a moved task.

## What does BD10b draw?
- Task drawer: one value row a field after "Labels", the field's name as the row's label, the value drawn and edited in place as that type's workflow cell; "None" when empty. Under the last one a quiet link "Fields", only for who may change the channel's settings.
- The window "Task fields", opened by that link and by "Task fields" in the board's "⋯" menu at the toolbar's end: a dialog, its head with "4 of 10". A row a field: name, the type's label in quiet text, the switch "On the card", a "⋯" menu with "Rename", "Choices" (status only), "Move up", "Move down", "Delete the field" (asks, naming how many tasks hold a value).
- Its foot "Add a field": the name, the type select, then what the workflow tables' column form asks for that type (decimals, currency, date with time, choices one a line).
- Board card: the fields marked "On the card" as one quiet line under the labels, "Budget 12.000 ₺ · Stage Review"; an empty value is not drawn, a ticked checkbox is its name with a tick. List, Timeline, My Tasks, Planning Board and calendar show nothing.
- "Duplicate" carries the values. At phone width the window is a bottom sheet.
- No new part: value rows, dialog, switch, menu and quiet text are the Design examples screen's. The drawing: `workspace/workspace-board-depth-fields-share-drawing.md`; where it and these words differ, the drawing wins.

## What does BD10c build (Flows)?
- A condition on a task field where a flow's start names a channel: the field picker lists that channel's fields under "Task fields", compared as a workflow table column of the type is.

## In which order?
- BD10a first; it draws no screen. BD10b and BD10c after it and after their drawing (owner 2026-12-03: no step without its drawing), side by side: BD10b is the board's and the drawer's scripts, BD10c the flow canvas's.
