---
name: bug-hunt-areas-channel-task-fields
description: The bug hunt in a channel's own task fields (2026-12-08, #14232; BD10a, BD10b, BD10c): five faults fixed, the screens opened on a sandbox, what read clean, what was left
---

## Which area was it?
- A channel's own task fields: `includes/workspace/task_fields.php`, `api_task_fields.php`, the task-field parts of `tasks.php`, `assets/js/workspace_task_fields.js` (the drawer's value rows, the "Task fields" window, the Board card's line) and the flow condition on a field (`flow_conditions.php`, `steps.php`, `flow_anchors.php`).
- Held by other PRs and left alone: `workspace.js` ("Duplicate" carrying values), `api.php`, `channel_board.php`, `channel_export.php`, `templates.php`, `flows.php`.

## What was fixed?
- Choices: dropping a status choice and adding one later gave the new choice the dropped key, so the tasks still holding it read as the new choice. The window now passes the keys the channel's tasks hold (`ws_task_field_held_values()`) to the workflow tables' `ws_wtable_screen_status_choices()`, as a table does with its rows.
- Rename: Esc in the window's Rename saved the typed name, because Chromium blurs the removed field while the rows are drawn again. Esc now gives the name up first (`state.renameStop`).
- Date: in the drawer the calendar stands open under the typed box and closes on blur, so a press on "Save" moved the button away and saved nothing; Enter was heard on the hidden native field. The foot keeps the focus, the typed text is written before it is read, Enter is heard on the picker.
- Long values: a long status choice ran past the drawer at 390 px and wrapped into a narrow box on the card; the pill, the card's value and a long field name now end in an ellipsis with the whole text as the title.
- The window's empty line now keeps 12 px from the head.
- Tests: `tests/workspace_task_fields_test.php`.

## What was opened on a sandbox?
- Board with two fields on the cards, the drawer with all seven types (empty and filled, the longest choice and name), the window, its row menu, Choices and Add forms, the empty window: light and dark, 1,440 and 390 px. Every value saved through its row; a third "On the card" refused and the switch turned back.

## What read clean?
- The ten-field and two-on-card limits, the fixed type, name uniqueness without case, the move order, the value checks (the tables' own), a deleted field's and a moved task's values left out on read, the API routes with dry runs and their refusals, the template clean-up, the flow condition's comparisons per type and its publish check.

## What is left?
- The window's Add form cuts a name at 64 characters while the store takes 120; Rename has no cut. Not a fault a person meets.
