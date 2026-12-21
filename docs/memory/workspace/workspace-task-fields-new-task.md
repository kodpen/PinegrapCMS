---
name: workspace-task-fields-new-task
description: The "New task" window draws the channel's task fields part (TF2); values are checked when typed and written with the new task
---

## What does the "New task" window show?
- The same part (`PGWsTaskFields.part()`, not a copy) under the chips when the chosen channel has a field; the cells and controls as on the page, no "Edit fields" and no "Add a field".
- `newFieldsLoad()` in `workspace_task_read.js` reads the rows with `ws_task_field_new` (channel_id; a duplicate's values as `stored`, each kept on its own as "Duplicate" writes it). Choosing another channel in "Post the card in" draws that channel's fields, empty.
- A value chosen goes through `parts.hold()` instead of a write: `ws_task_field_new` with every value (`values`, the column form's text) checks them (`ws_task_field_new_values()`, pure, `tests/workspace_task_fields_test.php`) and answers the rows; a refusal stands under its control and the value before comes back.
- "Create the task" sends `field_values` (a text box typed in and left by the press counts). `ws_task_save` checks them with `ws_task_field_new_check()` before the task is made: a refusal (field `tf-<id>`) keeps the window open with the sentence under its control. After the task is made they are written with `ws_task_update()`, the write path of `ws_task_field_value`; the duplicate's separate `ws_task_field_value` call runs only when the part sent nothing.

## Where is it?
- JS: `newFieldsLoad()`, `newFieldsHeld()`, `newFieldsDraw()`, `newFieldParts()` in `assets/js/workspace_task_read.js`; `parts.hold` in `save()` of `workspace_task_fields.js`; `field_values` in the drawer's `values()` and `fieldRefused()` in its `save()` (`workspace.js`).
- Server: `ws_task_field_new` in `ws_task_field_panel_action()` (`task_fields.php`); the check and the write in `ws_task_save` (`includes/workspace/actions.php`).

## Why?
- Owner (2026-12-21, `workflow/decisions-made-workspace-89.md`): values are typed while the task is made, not after. Step TF2 of `plans/task-fields-in-place.md`.

Related: docs/memory/workspace/workspace-task-fields-screens.md, docs/memory/workspace/workspace-task-fields.md
