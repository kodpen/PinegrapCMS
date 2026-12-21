---
name: workspace-channel-board-columns
description: The Board tab's own columns (BD2, #13184; menu redrawn by TL5): "By status" draws a channel's columns, the column menu, "Add a column", the work limit, drops and "Move to"; the actions behind them
---

## What does "By status" draw?
- A channel that made columns (`ws_channel_stages()`): one column a row, statuses in their fixed order, inside a status by place (`ws_channel_board_stage_order()`). A channel that made none: the five statuses as before, each carrying a `stage` with id 0 and `ref` its status key.
- Built by `ws_channel_board_stage_columns()` (`includes/workspace/channel_board.php`, pure, `tests/workspace_channel_board_stages_test.php`): a card goes to `ws_channel_stage_of_task()`'s column; every "Done" column keeps its own "n finished earlier"; "Cancelled" stands only with "Show the cancelled ones".
- A column carries `stage` (id, ref, status, tone, work_limit, takes_limit, single, first, last, heir, tasks) and `rule_key`: the rule lines stand under the first column of a status. The board answer carries `stages` (can_manage, can_add, statuses, tones).

## Who sees the menu and "Add a column"?
- Who may change the channel's settings (`ws_can_manage_channel()`), once the upgrade is in. Others see neither.
- "Add a column" stands after the last column of "Waiting", not at 12 columns. Its form offers "To do", "In progress", "Waiting", "Done"; the new column takes the first tone no column wears.

## What does the column menu hold?
- Built from Board F of `workspace-task-look-drawing.md` (TL5, #15232). At the top the name as a field with the column's dot: a press puts the cursor in it; Enter saves and closes, Esc gives the typed name up, an empty name puts the old one back.
- "Colour": a small label over eight dots across the menu's width, the chosen one ringed with a tick; a press saves at once and the menu stays open.
- "Work limit": a stepper (minus, the number or "No limit", plus; 0 to 999, minus at 1 gives "No limit"; `stageLimitStep()`, `tests/workspace_column_menu_test.php`), saved 600 ms after the last press.
- "Move left" / "Move right": two buttons side by side, the one that cannot move dimmed. "Delete the column" under a hairline: asks, naming the heir; dimmed on a status's only column.
- "Done" has no "Work limit"; "Cancelled" only the name and "Colour". The head no longer turns into a rename field.
- 284 px wide on the desktop (dots 24 px, stepper 30 px, buttons 36 px). At phone width a bottom sheet (dots 36 px, stepper 42 px, buttons 46 px); the first tone takes the focus, not the name, so no keyboard rises.
- A name or limit not yet saved is saved as the menu goes (`open.flush`). What was written while it was open reads the board again once those writes are in.
- A sync reading (`stamp()`) waits while a menu or the add form is open.

## What was left unchecked?
- "Move left" / "Move right" enabled (the sandbox had one column a status, so both were dimmed; the path is the same `ws_channel_stage_move`), and Safari and Firefox (Chromium only) (#15232).

## How does a move write?
- "By status" drops a card at a place: `ws_task_place` writes the column through the same doors, then the place (`workspace-board-card-place.md`). Elsewhere a drop on a column the channel made: `ws_task_stage` (`ws_task_set_stage()`); on a default column: `ws_task_status`. The drop place reads "Drop here: goes to “name”" on own columns.
- The card's context menu adds "Move to" rows of the columns (a tick on its own; a status with several columns prefixes its status name) when the channel made columns.
- Over the work limit the pill reads "7/5" in amber; nothing is refused.

## Which actions are there?
- `ws_channel_stage_add`, `_change` (only the fields sent), `_move`, `_delete`, taking `stage` = a column id or a status key; classed `manage` in `ws_direct_action_classes()`. `ws_task_stage` takes `task_id` and `stage`.
- `ws_channel_stage_move_rules()` refuses a move past a column of another status (#13184).

Related: docs/memory/workspace/workspace-board-columns.md, docs/memory/workspace/workspace-channel-board-tab.md
