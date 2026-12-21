---
name: workspace-task-fields-screens
description: A channel's own task fields on screen: the part "Fields" with controls in place on the task page (TF1) and in "New task" (TF2), a field made from the task, the window "Task fields", the card line
---

## Where are the parts?
- `assets/js/workspace_task_fields.js` (`PGWsTaskFields.part`, `.addForm`, `.open`, `.cardLine`), bundled in `workspace.min.js`; words `ws_task_field_js_strings()` (`tf_*`).
- Server: `task_fields.php` under "The screens" (`ws_task_field_drawer()` gives `field_drawer`: rows, manage); tests `tests/workspace_task_fields_test.php`.

## What does the task page show?
- A part "Fields" under the chip line and above the description, drawn only when the channel has a field; its heading as the page's other parts (`.ws-tr-label`).
- `fieldCells()` in `workspace_task_read.js` (pure, `tests/workspace_task_read_test.php`) gives the cells, one a field in the window's order, empty or not, and three flags: `edit` and `add` for who manages the channel (`add` only under `WS_TASK_FIELDS_MAX`), `fresh` for a channel with no field.
- A cell: the 12 px quiet name over the 36 px control; two columns, one and 44 px under 576 px.
- Text, number, money: a `pg-input` box (figures `inputmode="decimal"`, money's currency after it). Enter or leaving it saves; Esc puts the stored value back.
- Status: the head's choice pill (`ws-tr-status`) in the choice's tone; it opens the menu of choices with "None". Person: a button with the face and first name, or "Nobody" quiet; it opens the people picker. Date: a button with the date, or "No date" quiet; it opens the page's month (`pickDate()`, `own`) with "Clear"; "With the time": the date box. Checkbox: the look's switch, saved at once.
- One value a post: `ws_task_field_value`, written by `ws_task_update()`. A save draws the page again with the head's "Saved"; a refusal stands under its control (`.ws-tr-why` in the cell) and the stored value comes back.
- Who may not change the task reads the values as text, an empty one as "—". No field is a chip or a tile of "Add".

## What does the "New task" window show?
- The same part under the chips: `workspace-task-fields-new-task.md`.

## How is a field made from the task?
- For who manages the channel (`field_drawer.manage`): the heading's quiet icon button "Edit fields" opens the window; after the last cell the dashed "Add a field" opens the window's add form in the part (`addForm()`: Name, Type, the type's options, "The type is chosen once.", "Cancel", "Add"). After "Add" the page is read again and the new field's control has the focus.
- A channel with no field: no part. "Add" ends with the group "This channel's fields" and one tile "New field" with the line "A value of your own on every task of this channel…"; it opens the same form in the box's place.
- "Task fields" stays in the task's and the board's "⋯".

## What does the window "Task fields" do?
- A dialog 520 px wide (a bottom sheet below 768 px): "4 of 10" by the title, a row a field (type tile, name, type, switch "On the card", "⋯").
- With no field it says "No fields yet. A field is a value of your own on every task of this channel, such as a budget, a stage or a customer."
- The switch saves at once; a third is refused. "⋯": Rename, Choices (status only), Move up, Move down, Delete the field (asks first).
- The foot: "Add a field" (the task page's form, `newFieldFields()`, `formNode()`) and "2 fields can be on the card."; at ten fields the limit's line.

## What else shows them?
- The channel Board's card: `field_line`, the fields "On the card" (two at most) as one 12 px line under the labels. "Duplicate" carries the values (`ws_task_duplicate_defaults()`) into the "New task" part.

## Why?
- Owner (2026-12-21, `workflow/decisions-made-workspace-89.md`): one value took ten presses and nothing on the task said fields exist. Steps TF1 and TF2.

Related: docs/memory/workspace/workspace-task-fields.md, docs/memory/workspace/workspace-task-page-top.md, docs/memory/workspace/workspace-board-depth-fields-share-drawing.md
