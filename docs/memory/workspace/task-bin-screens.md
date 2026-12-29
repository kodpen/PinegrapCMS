---
name: task-bin-screens
description: The screens of the Workspace task bin (PR #17274): Delete in the task menu, the confirm, the Undo toast, the Deleted tasks view of the Tasks screen and a channel's list, Restore and Delete for good
module: ws_task_bin
---

## Where is "Delete" on a task?
- Last in `taskMenu()` (workspace.js), under a divider, in the danger colour, when the task carries `can_delete`: every task menu (the task page's "⋯", the Board card, list rows, the card in a channel, the phone sheet). `can_delete` comes from `ws_task_can_delete()` on `ws_tasks_list()` rows, `ws_task_detail()` and `ws_channel_board_task_card()`; a caller building its own task object passes it on.
- It asks first with `ask()`: "Delete this task?", "It can be brought back for N days." (`CFG.task_bin_days`, the Recycle Bin's days), "Delete" / "Cancel".
- Before it opens, `deleteTask()` asks `ws_task_delete` with `ask`, which deletes nothing and answers `repeat`: for the newest copy of a running repeat the dialog adds that no next copy is made while the task is deleted, that the repeat ends when it is deleted for good, and that "Cancelled" skips only this copy (`ws_task_bin_repeat_line()`, #22788).
- After `ws_task_delete` the drawer open on the task shuts, the list behind it is drawn again (the drawer's `onSaved`, not the task page's onChange, which would open the task again), and a toast says "Task deleted" with "Undo" (`ws_task_restore`).

## Where is "Deleted tasks"?
- The Tasks screen: one more view beside My time (`scope` 'deleted' in `startTasks()`); like My time it hides Filter, the search and List/Board. All the binned tasks the reader may bring back.
- A channel: one more choice of the List view's status select of the Board tab (`workspace_board_channel.js`) and of the Tasks tab of a room without a board (`drawTasks()`); both go through `taskListInto()` with status 'deleted'. The channel's binned tasks.
- Both are shown while `CFG.task_bin_days` is not 0 (0 before the upgrade). The list is `taskBinRows()`; empty: "No deleted tasks."

## What does a row show?
- Number and title, "Deleted by X, <when>", the days left (red at 3 or less), then `#channel` on the Tasks screen. A row does not open the task.
- "Restore" on the row from 576 px; under it in the row's "⋯" only. "⋯" and the context menu: Restore, then "Delete for good" (danger) with its own confirm, "Delete this task for good?", "It cannot be brought back."; left out for a task with time on an invoice (`can_purge`).

## Which panel actions?
- `ws_task_delete`, `ws_task_restore`, `ws_task_purge`, `ws_task_bin` (`channel_id` narrows it; classed `item` in `ws_direct_action_classes()`, so a direct message or assistant talk refuses it).
- `ws_task_purge()`: the people who may restore; a task with time on an invoice is refused ("Time on this task is on an invoice, so it stays in the bin."); a Site Log line.
- Who deleted is not stored: `ws_task_bin_list()` reads the first `<@user:N>` of the task's system line written at or after `deleted_at` (`ws_task_bin_deleter_from_line()`); a personal task's deleter is its maker.

## When is the view drawn again?
- `taskBinRows(container, channelId, redraw, alive)`: `redraw()` after a restore, a delete for good or a refusal of the server (somebody else took the row); the Tasks screen then reads the views' counts too. `alive()` keeps a late answer off another view.

## A menu sheet's danger row?
- Under 576 px a menu is a bottom sheet (`menuSheet()`); its danger rows (Delete, Leave the channel) were drawn plain, as `.ws-ctx-danger` was coloured only inside `.ws-ctx`. `.ws-tools-sheet-item.ws-ctx-danger` now takes `--pg-danger-fg-emphasis` (#17274).

Related: docs/memory/workspace/task-bin.md, docs/memory/workflow/decisions-made-workspace-88.md
