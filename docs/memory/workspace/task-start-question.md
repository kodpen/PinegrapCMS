---
name: task-start-question
description: Where "Start work" asks "Start anyway?" for a Workspace task that waits for an open task, how each menu gets the open blockers, and the places that ask nothing (#17650, #17868)
---

## When is it asked?
- "Start work" on a task with an open task in front (Dependencies) asks "Start anyway?" and names them: `PGWsTaskLinks.confirmStart(blockedBy, helpers)` in `assets/js/workspace_task_links.js`. Nothing is refused: a yes starts it.

## Where do the open blockers come from?
- `taskMenu()` in `workspace.js` reads `task.blocked_by` of the object it is handed, so a card or a bar hands it `PGWsMyTasks.parts.menuTask(item, blockers)` (`workspace_my_tasks.js`), never an object of its own. Left out, the task starts without a question (the fault of #17650).
- List rows, the drawer: the task's own `blocked_by` (`ws_task_links_open_map()`).
- My Tasks' Board: the list rows of the same answer (`PGWsMyTasksBoard.withTasks()`), no extra request.
- A channel's Board, a task card in the conversation and a Planning Board bar (no `blockers` handed to `menuTask()`): `PGWsTaskLinks.reader(taskId)`, a function `confirmStart()` calls; it reads `ws_task_get` once "Start work" is pressed. That action also marks the task's notifications read, as "Select a cover…" in the same menu does. A failed read asks nothing; the start itself then says what is wrong.
- The "Begin" button of a conversation card: its `data-ws-blocked`.
- Never use a channel Board card's own `blocked_by` for it: those are bare ids of tasks on the board, done ones too, for the Timeline's arrows (`ws_channel_board_with_links()`).

## What asks nothing?
- A card dragged (or put by "Move to…") into "In progress": whether it should is open.

Tests: `tests/workspace_my_tasks_board_first_test.php`, `tests/workspace_task_links_hunt_test.php`.

Related: docs/memory/workspace/task-links-hunt.md, docs/memory/workspace/workspace-board-card-menu.md
