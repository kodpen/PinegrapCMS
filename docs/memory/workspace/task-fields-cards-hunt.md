---
name: task-fields-cards-hunt
description: The bug hunt of a channel's task fields on cards, rows and in the Board's filter (2026-12-28, #22492): what was fixed, what read clean, what was left
---

## What did the hunt read?
- `includes/workspace/task_fields.php`, `assets/js/workspace_task_fields.js`, and the field parts of the Board, the List view, My Tasks, "Duplicate" and the task page, at 1,440 and 390 px, light and dark.

## What was fixed (#22492)?
- Two people saving different fields of one task at the same moment lost one of the values: the whole set was written from an earlier read.
- A text with a line break (written over the API or by a flow) lost it when its box on the task page was only entered and left: an `<input>` drops the break, and the box took that for a change. `textControl()` compares with what the box showed (`shown`).
- The same whole number written again announced `workspace.task.fields_changed` (5.0 checked, 5 stored).
- "Filter" ran past the window's foot when a field's values were a longer list than the fields: `filter()` places the box again at each drawing (`place()`).

## How are two writes at once kept?
- `ws_task_fields_write()` lays only the fields a write names over what the task holds by then (`ws_task_field_values_over()`); the row takes them only while its `fields` text is the one read, else it is read again. Two values for the same field: the later one stays.
- `changed` compares values as stored (`ws_task_field_values_changed()`).

## What read clean?
- Every type's badge; 0 and "0" shown, empty and unticked not; figures typed with a comma, a dot, spaces; refused values, the stored one staying; HTML, emoji, Arabic, long names and values.
- A person who left, a closed account, one outside the channel; a deleted choice on the card and in "Duplicate".
- The filter by status, checkbox and person on the Board and the List view; its choice renamed (stays, new name), its choice or field deleted (goes from the toolbar); Tab, Enter, arrows and Esc alone.
- A field of another channel in My Tasks; a reader who may not write; 600 cards with five badges each (the board's answer under 100 ms).
- "Add a field" on the task page: Enter pressed twice makes one field.

## What was left?
- Read in the code, not tried: "Duplicate" fills the same one-line box, so the copy's text has no line break.
- The filter's people are the channel's ("Who"): a value naming someone outside it cannot be picked.
- Read in the code, not tried: when the value was saved but reading the task again failed (connection lost between the two), the box shows the old value with the error until the page is opened again.
- Read in the code, not tried with two zones: a field's date is kept and shown as typed, with no zone.

Related: docs/memory/workspace/workspace-task-fields-badges.md, docs/memory/workspace/workspace-task-fields-card-parts.md, docs/memory/workspace/workspace-task-fields.md, docs/memory/workspace/workspace-task-fields-screens.md
