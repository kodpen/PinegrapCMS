---
name: workspace-task-fields-screens
description: A channel's own task fields on screen: the part "Fields" with controls in place on the task page (TF1) and in "New task" (TF2), a field made from the task, the window "Task fields", the card line
---

## Where are the parts?
- `assets/js/workspace_task_fields.js` (`PGWsTaskFields.part`, `.addForm`, `.open`, `.cardLine`) in `workspace.min.js`; words `ws_task_field_js_strings()` (`tf_*`).
- Server: `task_fields.php` under "The screens" (`ws_task_field_drawer()` gives `field_drawer`: rows, manage); tests `tests/workspace_task_fields_test.php`.

## What does the task page show?
- A part "Fields" under the chip line and above the description, drawn only when the channel has a field; its heading as the page's other parts (`.ws-tr-label`).
- `fieldCells()` in `workspace_task_read.js` (pure, tested): a cell a field in the window's order, empty or not, and three flags: `edit` and `add` for who manages the channel (`add` only under `WS_TASK_FIELDS_MAX`), `fresh` for a channel with no field.
- A cell: the 12 px quiet name (an ellipsis when long) over the 36 px control; two columns in the drawer and on the page, one and 44 px under 576 px.
- Text, number, money: a `pg-input` box (figures `inputmode="decimal"`, money's currency after it). Enter or leaving it saves; Esc puts the stored value back.
- Status: the head's choice pill (`ws-tr-status`) in the choice's tone; it opens the menu of choices with "None". Person: a button with the face and first name, or "Nobody" quiet; it opens the people picker. Date: a button with the date, or "No date" quiet; it opens the page's month (`pickDate()`, `own`) with "Clear"; "With the time": the date box. Checkbox: the look's switch, saved at once.
- One value a post: `ws_task_field_value`, written by `ws_task_update()`. A save draws the page again with "Saved"; a refusal stands under its control (`.ws-tr-why`) and the stored value comes back. A box typed in meanwhile keeps its text and focus (`typedBox()`); a picker opened meanwhile opens again (#17354).
- Who may not change the task reads the values as text, an empty one as "—". No field is a chip or a tile of "Add". "New task": `workspace-task-fields-new-task.md`.

## How is a field made from the task?
- For who manages the channel (`field_drawer.manage`): the heading's quiet icon button "Edit fields" opens the window; after the last cell the dashed "Add a field" opens the add form in the part (`addForm()`: Name, Type, the type's options, "The type is chosen once.", "Cancel", "Add"). After "Add" the page is read again, the new control focused.
- A channel with no field: no part. "Add" ends with the group "This channel's fields" and one tile "New field"; it opens the same form in the box's place; after "Add" the part is drawn, the control focused.
- "Task fields" stays in the task's and the board's "⋯".

## What does the window "Task fields" do?
- A 520 px dialog (bottom sheet below 768 px): "4 of 50" by the title, a row a field (type tile, name, type, "On the card", "⋯").
- With no field it says "No fields yet. A field is a value of your own …".
- The switch saves at once, any number of them; a new field starts with it on. "⋯": Rename, Choices (status), Move up/down, Delete the field (asks); the open menu scrolled into view.
- The foot: "Add a field" (the task page's form, `newFieldFields()`, `formNode()`); at 50 fields the limit's line.

## What else shows them?
- A board card (the channel's Board, My Tasks' Board): `field_line`, every field "On the card" as one 12 px line under the labels (`workspace-task-fields-card-parts.md`). "Duplicate" carries the values (`ws_task_duplicate_defaults()`) into the "New task" part.

## Why?
- Owner (2026-12-21, `workflow/decisions-made-workspace-89.md`): one value took ten presses and nothing on the task said fields exist. TF1 (#17315) page, TF2 (#17330) "New task".

Related: docs/memory/workspace/workspace-task-fields.md, docs/memory/workspace/workspace-task-page-top.md, docs/memory/workspace/workspace-board-depth-fields-share-drawing.md
