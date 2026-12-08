---
name: workspace-task-fields-screens
description: A channel's own task fields on screen (BD10b): the drawer's value rows and "Fields", the window "Task fields", the Board card's line, "Task fields" in the board's "⋯" menu, "Duplicate" carrying values
---

## Where are the parts?
- `assets/js/workspace_task_fields.js` (`PGWsTaskFields.rows`, `.open`, `.cardLine`), in the `workspace.min.js` bundle after `workspace_task_labels.js`. Its words: `ws_task_field_js_strings()` (`tf_*`), merged in `screen.php`.
- The server half sits in `task_fields.php` under "The screens": `ws_task_field_rows()`, `ws_task_field_window()`, `ws_task_field_card_parts()`, `ws_task_field_board_lines()`, `ws_task_field_panel_action()`; tests in `tests/workspace_task_fields_test.php`.

## What does the task drawer show?
- After "Labels" one value row a field of the task's channel, in the window's order (`field_drawer.rows` on `ws_task_detail()`); "None" when empty, an empty checkbox is its empty box.
- A value is edited in its row: text, number and money become a field in place (Enter and leaving save, Esc gives up); status opens a menu of the choices with "None"; person the people picker; date a date box with "Clear" and "Save" (Enter saves; a press on the foot keeps the box's focus); a checkbox saves on the press.
- One value a post: `ws_task_field_value` (task_id, field_id, value as the field holds it), read by the workflow tables' `ws_wtable_screen_cell_from_form()` and written by `ws_task_update()`; a refusal stands under the row. Rows shown as text come from `ws_wtable_screen_cell_to_form()` and `ws_task_field_value_text()`.
- Under the last row the quiet "Fields" (sliders icon), only when `field_drawer.manage` (`ws_can_manage_channel()`); it opens the window and reads the task again when the window closes.

## What does the window "Task fields" do?
- A dialog 520 px wide: the title with "4 of 10" in quiet ink, the column head "On the card", a row a field (type tile, name, type label, the switch, a round "⋯"). A bottom sheet below 768 px (`ws-tf-sheet`).
- The switch saves at once; a third is refused with the store's sentence and turns back. The row's "⋯": Rename (a field in place; Esc gives it up), Choices (status only, the box "Choices, one a line" in the foot's place), Move up, Move down (off at the list's ends), Delete the field.
- Delete asks first (`ask: 1` gives `tasks`, how many hold a value): "Delete “name”?", "n tasks hold a value; the values go with it.", rose "Delete".
- The foot: "Add a field" and "2 fields can be on the card."; the form asks Name, Type (seven types), then the workflow tables' column form for the type (`ws_wtable_screen_options_from_form()`: decimals, currency, "With the time", choices one a line), "The type is chosen once.", Cancel and Add. At ten fields a quiet line says the limit instead.
- Opened by "Fields" in the drawer and by "Task fields" (first row) in the board's "⋯" menu, shown when the board read's `task_fields` is true. The board reads its cards again after a change.

## What does the Board card show?
- `field_line` on the channel Board's cards only (`ws_channel_board_tasks()`): the fields marked "On the card", two at most, as one 12 px line under the labels, "Budget 12.000,00 TRY · Stage ● Review". A long name or value ends in an ellipsis, as the drawer's status pill. Name in quiet ink, value in the card's ink, a status with its tone dot (gray without a colour), a ticked checkbox as its name with a tick, an empty value left out.
- My Tasks, List, Timeline, Planning Board, the calendar and the shared board page (`ws_share_link_board_card()` whitelists its keys) show no line.

## What does "Duplicate" carry?
- `ws_task_duplicate_defaults()` takes the values (`fields`); "Create the task" makes the copy, then writes them with `ws_task_field_value` (`values`, the stored JSON) on the copy's own write path.

Related: docs/memory/workspace/workspace-task-fields.md, docs/memory/workspace/workspace-task-read-page.md, docs/memory/workspace/workspace-board-depth-fields-share-drawing.md
