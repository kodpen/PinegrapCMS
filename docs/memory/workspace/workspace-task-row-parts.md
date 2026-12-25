---
name: workspace-task-row-parts
description: The parts of a Workspace task's row are built once (PGWsMyTasks.parts): column chip, priority, clip, notes, progress, made by, Mark done, the menu with its people, and who places them
---

## Where are the parts of a task's row built?
- `window.PGWsMyTasks.parts` in `assets/js/workspace_my_tasks.js`: `stage`, `priority`, `progress`, `madeBy`, `agentChannel` (task, helpers); `files`, `notes` (task, helpers, className); `fields` (task, helpers, letters: the badges of `workspace-task-fields-badges.md`); `done` (task, helpers, onChange, tick); `mark` (task, helpers, onChange: My Tasks' circle, or the state of a task the reader may not change); `menu` (node, task, helpers, onChange).
- Each part gives a node, or null for a task that has none. A new part of a row, or a change of one, goes there.
- The helpers are `rowHelpers()` in `workspace.js` (`partHelpers()` plus `progressBar`, `refMark`, `onContext`, `taskMenu`, `directMessage`); a Board card hands its kit.

## Who places them?
- My Tasks' `row()` (same file): one line.
- `taskRows()` (`workspace.js`): a channel's List, a room's Tasks tab, a record's window. It keeps its cards and adds what My Tasks does not show: repeat icon, status, estimate, time, lock, assistant, notes.
- `taskCard()` (`workspace_board_channel.js`): the column chip, the notes' and the files' counts alone; its priority flag, "3/5" and due chip are its own.
- `homeDue()` (`workspace.js`), Today's "Today and overdue" card: `mark` and `priority`; the title, the number and the due day are its own.
- Not yet on the set: the planning and calendar chips.
- All of them run on pages that load `workspace.min.js`, where the set stands before `workspace.js`. A Data table's board has row cards only and never asks for it.

## What does Mark done do?
- The same everywhere: the button is off while it saves; a refusal is said in a toast and the list is read again; a lost connection leaves the row and gives the button its focus back.
- Pressed from the keyboard, the focus goes to the row that took the done one's place (the last row when it was the last). `parts.refocus(container)` does it once `taskRows()` has drawn; My Tasks' lists, "With a notification" and Today (`refocus(page, 'today')`, the button that opens the task) each keep their own. The button is named "Mark done: <title>".
- `tick` draws the ticked circle at the end of a `taskRows()` row; without it, My Tasks' empty circle at the start.
- Before: in a channel's List the focus fell to the page's start and a refused task stayed, to be refused again.

## What is handed to the task menu?
- A row hands its task. A place that draws a card or a bar calls `parts.menuTask(item, blockers)`: a Board card, My Tasks' Board, a conversation's task card, a Planning Board bar. Never build that object by hand (`tests/workspace_task_row_parts_test.php`). `blockers`: `task-start-question.md`.

## What do the counts look like?
- `.ws-mt-count` (icon, 4 px, number) with the place's own class for size and colour. Notes are `bi-chat-left-text` everywhere; `bi-journal-text` is the Notes area's.

## How does a taskRows() row stand on a phone?
- Under 576 px (`.ws-row-task`) the title and its line take the first line; progress, counts, people and Mark done stand under it, Mark done at the end. On one line a task with every part showed no title at all.

Tests: `tests/workspace_task_row_parts_test.php` (the parts, the focus and the menu in Node).

Related: docs/memory/workspace/workspace-my-tasks-screen.md, docs/memory/workspace/workspace-channel-panes.md, docs/memory/workspace/tasks-merge-census-2.md, docs/memory/workspace/channel-list-week-end.md
