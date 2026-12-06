---
name: workspace-channel-board-tab
description: A channel's one Board tab (BM1 #11555, BM2): Board, List and Timeline views, tasks only, four groupings, the toolbar and its "⋯" menu, the kept view, ?view=, a room without it
---

## Which tabs does a channel show?
- With the board (`hasBoard()` in workspace.js): Messages, Board, Decisions, Files, Notes, Summary, Memory. Board carries the open tasks' count (`drawTabMarks()`, `counts.tasks`).
- Without it (a guest room, a discussion, an earlier version): the old list with its Tasks tab, unchanged (`drawTasks()`).
- `self.tab = 'tasks'` (the catch-up line's late tasks) becomes Board in the List view (`drawCenter()`); Board where there is none becomes Tasks.

## What are the three views?
- Board: the columns of `ws_channel_board`. List: the task cards with "Mark done" of `taskListInto()` (workspace.js, shared with `drawTasks()`), handed as `hooks.listInto`. Timeline (BD11): bars in rows by column, `workspace-channel-board-timeline.md`.
- The view is kept per browser in `localStorage` `ws-board-view` (`board`, `list`, `timeline`); `hooks.view` (from `self.boardView`) opens one view without asking it.

## What does the board hold?
- Tasks only (BM2): grouped by status (the channel's own columns when it made some, `workspace-channel-board-columns.md`), by person, by date or by label (`ws_channel_board_groupings()`). "By kind" went with its columns of decisions, files, the pinned message and the summary (owner 2026-11-24, `workflow/decisions-made-workspace-51.md`).
- An unknown grouping (a former `group_by=type`) is read as status, by the server and by `knownGroup()`; the API's enum follows the groupings, so it answers 400 there. A card's `message_id` and `url` stay in the API schema, always null. The old `.ws-cb-thumb` rules became the cover's `.ws-cb-cover` (BD7, `workspace-task-files-cover.md`).

## What does the toolbar hold?
- One `pg-toolbar ws-bar ws-cb-bar` drawn once a mount (`toolbar()`), so the search keeps focus: the Segmented control "Board" / "List" / "Timeline"; the grouping chips (Board), open / closed / all (List) or the scale "Week" / "Month" / "Quarter" (Timeline); the search (`barSearch()`); "Only mine"; "Filter" (`barFilter()`: urgency, person, "Label", "Show the cancelled ones" only while grouped by status, the switch "Show covers" in the Board view); the filled "New task".
- Then the board's "⋯" menu (`boardMenuRows()`): "Task fields" for who may change the channel's settings (`workspace-task-fields-screens.md`) and "Share the board…" or the open link with "Stop sharing" (`workspace-board-share-link.md`); hidden when it has no row.
- The bar parts come from workspace.js through `PGWsKit.bar`.
- From 768 px it is one wrapping bar; under 768 px two rows (RL6, `workspace-board-rounder-look.md`): the search with "New task", then one tools row that scrolls sideways.

## How does the List view filter?
- `ws_channel_tasks` reads `q` (title search), `priority`, `person` (0 all, -1 nobody, a user id) and `mine`; `ws_tasks_for_person()` (tasks.php) narrows by person, tested in `tests/workspace_channel_board_tab_test.php`.
- `person` and `mine` together keep the tasks both are on, as the board and its figures do (#11743; before, "Only mine" dropped the person).

## Which address opens it?
- `?view=board` the board even when the browser kept List (#11743), `?view=list` the List view; `?view=tasks` the List view, or the Tasks tab of a room without the board. `tabAddress()` writes it.

## What must the tab keep?
- No right of its own; a new part is a property of the task, as `workspace-board-design-rules.md` says, and a new table or column asks the architect first. A rule is a flow (`workspace-channel-board-rules.md`).
- Moving a card writes what its grouping is (column and status, people, due date, label), by pointer and by keyboard; the workflow table's board (`mountSource()`) is not touched.
- Without the flows' gate and right there is no "Automations" button and no rule line.
