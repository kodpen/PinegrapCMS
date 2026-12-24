---
name: tasks-merge-census
description: MC6 census of the task screens (2026-12-22): My Tasks, a channel's Board tab, the task card, the task drawer: what each has, what is one already, which code builds it
---

## What is already one?
- The task drawer: one for every screen (`taskDrawer` in workspace.js, 1,099 lines; its page `workspace_task_read.js`, 2,991). There is no separate task page: `workspace_tasks.php?task=N` opens the drawer over My Tasks.
- The Board: My Tasks mounts the channel's component (`mountSource()`), so columns, cards, dragging, keyboard and hand order are built once; its own part is `workspace_my_tasks_board.js` (172 lines).
- The task menu `taskMenu()`, "Deleted tasks" `taskBinRows()`, the bar parts (`barFilter()`, `barSearch()`), the read `ws_tasks_list()` + `ws_task_brief()`, the card's data `ws_channel_board_task_card()`.
- The row's parts are one set (`workspace-task-row-parts.md`). What is still built twice is the bar's fields and the two reads: `tasks-merge-census-2.md`.

## What does each side have?
| | My Tasks | A channel's Board tab |
|---|---|---|
| Enter | Workspace list's tools dock, `workspace_tasks.php`, dashboard links | the channel's tab, `?view=board` / `list` |
| Holds | the reader's tasks across channels, and those of no channel | one channel's tasks |
| Views | Mine, Given by me, My departments, Everyone, My time, Deleted tasks, each but My time counted | four figures: open, due this week, overdue, done in 7 days |
| Layouts | List, Board | Board, List, Timeline |
| Grouping | List: five date groups that fold; Board: five statuses | Board: status or own columns, person, date, label; List: none |
| Only here in "Filter" | Department, Made by agents, "Pressing, coming up" | Who, "Show the cancelled ones" |
| On both | open/finished/all, priority, Label, "Show covers", search | the same, the first in List only; Label adds the channel's own |
| Beside it | "Agent channels" | "Only mine", Automations, "⋯" (Task fields, Share the board…) |
| New task | button, "Add a task…" line (Mine) | button, a column's "+" and its "Add a task…" line |
| Hand order | the reader's own, under Mine only | the channel's, by status only |
| Only here | "With a notification", unread dots | column menu, work limit, files dropped on a card, live redraw (`stamp()`) |

## What has neither?
- No choice of sort, no period filter, no selection or bulk action, no export of a task list (a channel's export carries its tasks). Quick edit is the task menu and the card's cover and labels.

## What does a phone show?
- My Tasks: one bar row, views and "Filter" in "⋯", a column a screen. The channel: two bar rows, columns of `min(292px, 82vw)`, "Move up" / "Move down" in the menu of both. The drawer's pickers become sheets.

## What do empty and failed states do?
- My Tasks: "No tasks" with "New task", or "Nothing found" with "Clear". The channel's List: "All clear - no tasks here." even when a filter emptied it; a Board column "Nothing here.".
- A failed read is a toast on both. A refused "Mark done" reads the list again on both (`workspace-task-row-parts.md`).

## Who may use what?
- Both: `ws_can_see_task()` for each task, `can_edit` for a change. "Everyone" needs the team board right; columns, labels and task fields the channel's manager. My Tasks adds no right.

## Which code builds each?
- My Tasks: `startTasks()` (498 lines), `workspace_my_tasks.js` (642; `row()` 127, `addLine()` 159); action `ws_tasks`, `ws_tasks_status_board()` (45), `ws_tasks_view_counts()`.
- The channel: `workspace_board_channel.js` (3,726 lines, 111 functions; `toolbar()` 177, `taskCard()` 179), `workspace_board_timeline.js` (1,271); its List `taskListInto()` + `taskRows()` (146); actions `ws_channel_board` (142 + 86), `ws_channel_tasks`.
- The conversation's card: `ws_task_card_html()` (107, PHP): Begin, Done, Open it.

Related: docs/memory/workspace/tasks-merge-census-2.md, docs/memory/workspace/workspace-board-places.md
