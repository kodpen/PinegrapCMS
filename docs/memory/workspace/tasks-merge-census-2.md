---
name: tasks-merge-census-2
description: MC6 census, second part: what the task rows, bars and reads build twice, what differs for no reason, the other places that draw a task, the proposal with sizes and what needs the owner's word
---

## What is built twice?
- The row is placed twice, by `taskRows()` (workspace.js; a channel's List, a room's Tasks tab, a record's window) and My Tasks' `row()`, from one set of parts (`workspace-task-row-parts.md`); number, title, labels and due text stay each row's own.
- "Mark done" and the priority pill a second time on Today's card, the statuses' icons three times in channel_board.php.
- The List/Board choice: in words (`ws-board-view`) and as two icons (`ws-tasks-layout`).

## What differs for a reason?
- One line under date groups on My Tasks, cards in columns in a channel: owner (2026-11-10, 2026-11-27); the channel's List keeps its look (`workflow/decisions-made-workspace-51.md`).
- My Tasks' Board has five status columns, no own fields: it mixes channels. Hand order only under Mine (`workflow/decisions-made-schema-78.md`).
- Initials without photos on My Tasks: one line.

## What differs for none?
- "Today": My Tasks reads the reader's day, the channel's Board and List the site's; one task can be overdue on one alone. The week ends by the language on My Tasks, always on Sunday on the channel's figures.
- The List of a channel reads 200 tasks, everything else 500 (#17649).
- A cleared filter's empty state, progress as percent or as 3/5, "Message <name>" in the rows' menus alone; a channel's own row shows estimate, time, repeat, lock, assistant and notes, My Tasks' none.
- `decisions-made-workspace-90.md` is part built: Board first, agent channels shown at first, a file dropped on a card (#17651).

## Which other places draw a task?
- Own drawing over the shared drawer: Planning Board and Work Calendar chips (`startBoard()`, `taskChip()`; the calendar's day list a third row, on `.ws-list-row`), My calendar, Today's "due" card, search results.
- The dashboard's My tasks and Week cards and widgets 27, 29: `ws_tasks_list()`, their own rows. A shared board's page: own PHP card from the Board's data, on purpose (a whitelist).
- A personal plan's step: a pill that opens the drawer. An assistant: a proposal card, not a task row. A record's window: `taskRows()`.

## What is the proposal?
- Not one screen: My Tasks is a person's work, the Board tab a channel's. One row builder and one read; each screen keeps its grouping and layout.
- 1 (small): `ws_channel_tasks` reads as the Board does (500, person and label in SQL, `ws_tasks_filters_sql()`); #17649.
- 2 and 3 are built: one `menuTask()` and one set of row parts (`workspace-task-row-parts.md`).
- 4 (small): `barEmptyFound()` in the channel's List; one status icon list in PHP.
- 5 (several, only on the owner's yes): `taskRows()` goes and the channel's List is My Tasks' one-line list with its date groups.

## What needs the owner's word?
- 5, since it ends the cards of 2026-11-10; which facts a row then shows (time, estimate, lock, assistant).
- Whether a channel's Board reads "today" on the reader's day: two people may then see different overdue counts.
- Not asked again: tabs in one (2026-11-24), no saved views (2026-11-20), hand order (schema-78), My Tasks' opening (workspace-90).

Related: docs/memory/workspace/tasks-merge-census.md, docs/memory/workflow/decisions-made-workspace-90.md
