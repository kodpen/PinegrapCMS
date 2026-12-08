---
name: bug-hunt-areas-channel-stages
description: Bug hunt of a channel's own board columns (2026-12-08): what was read, the two faults fixed (doubled default columns, a typed work limit lost), what was left and why
---

## What did the hunt read?
- `includes/workspace/channel_stages.php` whole, the panel actions `ws_channel_stage_*` and `ws_task_stage` / `ws_task_status` in `includes/workspace/actions.php`, the API routes of `includes/workspace/api_stages.php`, and the column parts of `assets/js/workspace_board_channel.js` (menu, Rename, Colour, Work limit, Move, Delete, "Add a column", drops, "Move to").
- Read only: `channel_board.php` (`ws_channel_board_stage_columns()`, totals, stamp), `templates.php` and `board_import_write.php` where they write columns.

## What was fixed?
- Doubled columns: the column actions run with the session closed, so two first writes at once on a board that made no column (two colours pressed quickly, two managers) each found no rows and each wrote the five defaults: ten columns and two "Cancelled". `ws_channel_stages_ensure()` now reads again and writes under a named lock a channel, `ws_channel_stages_lock_name()` (database in the name, as GET_LOCK names are server-wide).
- Lost work limit: a limit typed in the column menu was saved only on Enter or blur; Firefox and Safari fire no blur on a field taken out of the page, so closing the menu by a press outside it or Esc dropped it. `stageMenuClose()` now calls the menu's `open.flush` (the limit's save) before removing it.
- Tests: `tests/workspace_channel_stages_test.php` (lock name, lock in `ensure`), `tests/workspace_channel_board_stages_test.php` (flush before removal).

## What was read clean?
- Find by id or status key, the heir of a delete, the move rules (positions stay in status order through add, move, delete, templates and import, so position neighbours are the board's), the add and change rules, the stage chip, the drawer menu, drops and "Move to", the stamp that pauses while a menu, rename or add form is open.

## What was left, and why?
- A column deleted sends no `workspace.task.column_changed` for its tasks: the docblock of `ws_channel_stage_delete()` decides so (the status stays).
- Two adds at once may pass the 12-column limit by one: rare, and the board still draws; not worth a lock on every write.
- A crafted request sending `name[]` stores "Array": no screen sends it.
