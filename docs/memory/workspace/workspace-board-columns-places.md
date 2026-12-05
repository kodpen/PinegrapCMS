---
name: workspace-board-columns-places
description: Where a task shows its channel's own board column outside the board (BD3): drawer status control and menu, task rows, My Tasks, cards outside their column, the task card message
---
## Which fields carry it?
- Plan step BD3, first PR #13462 (`plans/workspace-board-depth-stages.md`). `ws_task_brief()` adds `stage_tone` and `stage_chip` (`ws_task_stage_brief_fields()`); task events keep only `stage_id` and `stage_name`. `stage_chip` (`ws_channel_stage_chip()`) is the column's name, '' when the channel made none or the column is named as its status (letter case aside).

## How do the screens show it?
- Task drawer: the status pill reads the column's name with its dot in the column's tone. Its menu comes from `stage_menu` of `ws_task_detail()` (`ws_channel_stage_menu()`): a status with two or more columns is a capital group label over its rows, one with a single column shows that row alone; empty with no own columns, so the five statuses show.
- A menu row sends `ws_task_status` with `stage`, which goes through `ws_task_set_stage()`; a move inside one status asks neither the survey outcome nor "start anyway".
- A gray `.ws-stage-chip` with the column's 7 px dot: the List view's and other task rows (`taskRows()`), My Tasks' row, and a board card outside its own column (My Tasks' Board, "By person", "By date"), before the labels. The channel's task card message reads the column in its status pill, the status in its title.
- `/task` and an item made into a task write `stage_id` 0: the first "To do" column. Planning Board and calendar show nothing.
- Channel export: a task's line reads "Copy (In progress)" where the column's chip has a name (`ws_channel_export_task_line()`, key `column`).
- Not yet built: Flows boxes' column field and the start filter "comes to the column", the board rule line by column, the template screen listing the columns (`workspace-board-columns-api.md`).

Related: docs/memory/workspace/workspace-board-columns.md, docs/memory/workspace/workspace-board-columns-api.md, docs/memory/plans/workspace-board-depth-places.md
