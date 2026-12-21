---
name: task-fields-in-place
description: Plan (owner 2026-12-21): a channel's own task fields stand on the task as a part "Fields" with controls in place, and a field is made from the task; steps TF1, TF2
priority: 7
---

## Why?
- Owner (2026-12-21, `workflow/decisions-made-workspace-89.md`): adding a field was hard and he could not tell what it is for; the task should give the input itself. On a sandbox one value took ten presses and nothing on the task said that fields exist.

## Which steps?
- TF1 (M) free: the part "Fields" on the task page and a field made from the task.
- TF2 (S) free: the part in the "New task" window.

## What does TF1 change?
- The task page (`workspace_task_read.js`, `workspace_task_fields.js`) draws a part "Fields" under the chip line and above the description, when the channel has a field. The part's heading as the page's other parts.
- A cell a field, in the window's order: the field's name in 12 px quiet ink (an ellipsis when long), under it the control, 36 px high. Two columns in the drawer and on the page, one column and 44 px under 576 px.
- Text, number and money: a text box of the look (number and money with the numeric keypad, money with its currency after the box). Enter or leaving the box saves; Esc puts the stored value back. No "Save" button.
- Status: the look's choice pill with the tone dot; it opens the menu of choices with "None" as today. Person: a button with the face and first name, or "Nobody" in quiet ink; it opens the people picker. Date: a button with the date, or "No date" in quiet ink; it opens the month with "Clear". Checkbox: the look's switch, changed at once.
- A save shows the page's "Saved" mark; a refusal stands under its control in the error colour and the stored value comes back. Who may not change the task reads the values as text, an empty one as "—".
- The chips of fields leave the chip line and the tiles of fields leave "Add": a field stands in one place.
- For who manages the channel the heading has, at its right, the quiet icon button "Edit fields" (the window "Task fields"), and after the last cell a dashed button "Add a field". It opens the window's add form in the part itself: Name, Type, the type's options, "The type is chosen once.", "Cancel" and "Add". After "Add" the new field's control has the focus.
- A channel with no field: the part is not drawn. For who manages the channel "Add" ends with the group "This channel's fields" and one tile "New field", with the line "A value of your own on every task of this channel, such as a budget, a stage or a customer." It opens the same form in the box's place; after "Add" the part is drawn with the control focused.
- The window "Task fields" says, with no field: "No fields yet. A field is a value of your own on every task of this channel, such as a budget, a stage or a customer." "Task fields" stays in the task's "⋯" and the board's "⋯".
- Unchanged: the Board card's line, the limits, the API, how a value is written (`ws_task_field_value`).
- The step's PR writes `workspace/workspace-task-fields-screens.md` and `workspace/workspace-task-page-top.md` anew for what it built.
- Tests: the pure function that gives the cells and who gets "Add a field" (`tests/workspace_task_read_test.php`). Screen check on a sandbox: no field, one field, ten fields with every type, a reader; 1440 and 390 px, both themes. Parts copied from Design examples.
- Any time. No schema. About 700 lines.

## What does TF2 change?
- The "New task" window draws the same part under its chips when the channel has a field, so the values are typed while the task is made. They are written with the new task, as "Duplicate" writes its copy's values.
- A refusal of a value keeps the window open with the sentence under its control.
- Screen check on a sandbox, phone and desktop. After TF1. About 300 lines.

Related: docs/memory/workflow/decisions-made-workspace-89.md, docs/memory/workspace/workspace-task-fields-screens.md, docs/memory/workspace/workspace-task-page-top.md, docs/memory/workspace/workspace-task-fields.md
