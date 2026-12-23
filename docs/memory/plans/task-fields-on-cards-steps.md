---
name: task-fields-on-cards-steps
description: Plan task-fields-on-cards, what each step TC1-TC6 changes: the limits, the reads that carry a task's card parts, the files and functions, the tests, the memory each corrects
---

## TC1: what changes in the limits and the reads?
- `WS_TASK_FIELDS_ON_CARD_MAX`, the refusal `card_full`, its sentence and `tf_card_max` go: `ws_task_field_rules()`, `ws_task_fields_for_card()`, `ws_task_field_window()`, `ws_task_field_error_text()`, `ws_task_field_js_strings()`. `WS_TASK_FIELDS_MAX` becomes 50.
- A field made without `on_card` starts on the card, at every door (screen, API, MCP); a field a site holds keeps its switch.
- The window "Task fields" loses its foot sentence about two fields (`workspace_task_fields.js`); a third switch saves.
- One function gives the card parts for tasks of mixed channels: one read of a channel's fields and one of the people a request, however many tasks. `ws_task_field_board_lines()` calls it. A part gains `type`, and a person's user id.
- `field_line` on `ws_tasks_status_board()` (My Tasks' Board), on the list reads behind `taskRows()` and My Tasks' List, and in the task card message's data. The shared board page gets none.
- API: the task object gains `field_line` as the board read's cards have it; the field routes' reference names 50 and no card limit (`api_task_fields.php`); schema and MCP tool in the same PR.
- Tests: a new field starts on the card; twelve fields on a card; the 51st field refused; two channels in one read; a deleted field; the shared board.
- Corrects `workspace/workspace-task-fields.md`.

## TC2: what draws the badges on a board card?
- `cardLine()` in `workspace_task_fields.js` draws the row of badges; `taskCard()` in `workspace_board_channel.js` places it.
- `.ws-tf-line`, `.ws-tf-part*` and `.ws-tf-sep` in `backend.src.css` are replaced; no rule is left that cuts a field's name.
- Corrects `workspace/workspace-channel-board-look.md`, `workspace-task-fields-screens.md`.

## TC3: what draws them on rows and the message?
- A part `PGWsMyTasks.parts.fields()`, built once, placed after the labels by `row()` (My Tasks' List) and by `taskRows()` in `workspace.js` (the Board tab's List, the Tasks tab, a record's window).
- The task card message: `ws_task_card_html()` draws the badges after `ws_task_label_chips_html()`, from the same parts; a test holds the PHP and the script drawing to one shape.
- Corrects `workspace/workspace-board-places.md`.

## TC4: what follows a change in the window?
- After a switch, a rename, a move or a delete, every board and list open in the browser is read again, My Tasks included, at the save and not at the window's close.
- A refusal of the window is said once: the owner's picture shows the same notice twice. A cause in the shared notice code is a `bug` issue, not this step.
- The screen check is the owner's path, on My Tasks' Board, then on the channel's Board tab, then on a List: open a task > "Fields" > "Add a field" > give it a value > the card behind shows it; then "Edit fields" and a switch off.

## TC5: which fields do the Board's filters take?
- The Board tab's toolbar (`toolbar()`, `clearFilters()`) offers the channel's fields of the types status (its choices), checkbox (ticked, not ticked) and person (people, nobody). The other types are not offered.
- Filtered in the read itself, for Board and List (`workspace/workspace-channel-board-list-read.md`); the API's board and task list reads take the same filter; schema and MCP in the same PR.

## TC6: what does a Trello import keep of custom fields?
- `customFields` become the new channel's task fields: checkbox, date, number and text as they are, a list as a status with its choices in the nearest tones. `customFieldItems` become the tasks' values.
- A field Trello shows on the card's front (`display.cardFront`) is marked "On the card". The preview counts the fields in its summary; the warning `custom_fields` goes (`board_import_trello.php`).
- Corrects `workspace/workspace-board-import-trello.md` and the "Not kept" line of `workspace-board-trello-compare.md`.

