---
name: workspace-my-tasks-board
description: My Tasks' Board layout (TM4): List/Board icons kept in ws-tasks-layout, ws_tasks_status_board() columns by status through the channel board's mountSource(), moves via ws_task_status
---

## Where is the layout chosen?
- In My Tasks' bar, a `pg-seg` of two icons (`bi-list-ul` List, `bi-kanban` Board; the name is a visually hidden label and the title). Kept per browser in `localStorage` `ws-tasks-layout` (`list` or `board`; the Board when nothing is kept, #17868). Not in My time.
- `assets/js/workspace_my_tasks_board.js` (`PGWsMyTasksBoard.control()` and `.mount()`, in `workspace.min.js`); `startTasks()` in `workspace.js` calls them. The screen loads `workspace_board_channel.min.js` for the `tasks` mode too (`ws_screen_assets()`).

## What does the board show?
- The same tasks as the list: the bar's view, Filter and search are sent to `ws_tasks` with `layout=board`, whose answer adds `board` from `ws_tasks_status_board($tasks, $status, $today)` (`includes/workspace/channel_board.php`, pure, `tests/workspace_my_tasks_board_test.php`).
- A column a status in `ws_task_statuses()` order, each with its dot (`dot: true`); Cancelled only when the status filter is not "Open tasks". With open tasks the Done column is empty, to drop a task in; a search names them (`workspace-search-words.md`). Cards in `ws_channel_board_compare()` order (priority, due date, newer); under "Mine" the placed ones after them.
- A card is built by `ws_channel_board_task_card()`, shared with a channel's board; the due chip reads the reader's day. My Tasks' cards carry no reminder or series mark (not read here). No New task, figures or Automations.
- The columns stay the five statuses, since the board mixes channels: a card names its channel's column as a quiet chip before its label chips, and shows no field line (`workspace-board-places.md`). "Filter" › "Label" narrows it as the list.
- A card wears its cover where the reader may open it (`workspace-tasks-view-counts.md`). The add line and date groups are the List's.

## Which board answer writes the count line?
- Only the answer to the latest `load()`. `load()` hands its `serial` to `drawTaskBoard(mine)`; the board's `read()` writes the count line, `taskCounts()` and `sideDue()` only when `mine === serial`, as the List layout does, and hands the board every answer (the channel board keeps its own serial). 
- Symptom fixed (#12493): an earlier `ws_tasks` answer wrote the old filter's count beside the new cards. Test: `tests/workspace_my_tasks_board_serial_test.php`.

## How is a card moved?
- Dragged, by the keyboard (Space, arrows, Enter), or by its menu's "Move to…" (a dialog; only on a task the reader may change). These write `ws_task_status`; under "Mine" a drop or the keyboard writes the person's own place too (`workspace-board-card-place.md`). A refusal toasts and the board is read again. Its other menu entries are `taskMenu()`'s.
- Click or Enter opens the task drawer. A dropped file: `workspace-board-file-drop.md`.
- `withTasks()` gives each card its list row's `blocked_by` ("Start anyway?", `task-start-question.md`) and `channel_id`.

## What did the board component get?
- `mountSource(pane, source)` takes, beside `load`, `move`, `open`, `texts`: `picker: false` (no column select on a phone; the columns scroll), `slots: true` (the dashed drop place), `menu(item, moveTo)` (a task card's menu, `moveTo(drop)` putting it in that column). A column with `dot: true` shows its status dot. A Data table's board passes none of them and is unchanged (`workflow-table-board.md`).

## How does it look on a phone?
- The pane is `.ws-pane-board.ws-mt-board`, the channel board's look. Under 768 px a column is the pane's full width and the columns snap as they scroll sideways (`.ws-mt-board` rules after the `.ws-pane-board` phone block of `backend.src.css`).

Related: docs/memory/workspace/my-tasks-over-limit.md, docs/memory/workspace/workspace-my-tasks-screen.md, docs/memory/workspace/workspace-channel-board-look.md, docs/memory/workspace/workflow-table-board.md
