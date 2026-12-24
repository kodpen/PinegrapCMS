---
name: workspace-channel-board-look
description: Channel Board tab look (BM3 #11670): the four figures as filters, column heads with the work limit, task cards with labels, column chip and field line, due chip, drop place
---

## What are the four figures?
- A "Figure grid" above both views (`figuresNode()` in workspace_board_channel.js, `.ws-cb-figures`): "Open tasks", "Due this week" (`channel-list-week-end.md`), "Overdue" (rose), "Done in the last 7 days" (green, `WS_CHANNEL_BOARD_FIGURE_DONE_DAYS`).
- The board first reads `WS_CHANNEL_BOARD_READ_LIMIT` (500) tasks, the rest as `workspace-channel-board-over-limit.md` says; when the read is full, the closed tasks of the last 14 days are read apart and merged (`ws_channel_board_merge_briefs()`, #11743), or a long channel's Done column and "Done in the last 7 days" missed them.
- A 0000-00-00 due date is none for the figures and for `overdue` alike (`ws_task_is_overdue()`, #11743).
- Counted on the server, pure: `ws_channel_board_figures()` and helpers (channel_board.php), `tests/workspace_channel_board_figures_test.php`; they count what the toolbar lets through.
- A figure is a button (aria-pressed, `active` in a subtle fill): it narrows both views to its tasks (`figure` of `ws_channel_board` and `ws_channel_tasks`, `ws_channel_board_figure_filter()` / `ws_channel_board_list_figure()`) in every grouping; a second press clears it. The other figures keep their counts.
- "Done in the last 7 days" (`workspace-channel-board-done-figure.md`): By person / By label put its tasks in their person's / label's columns; By date draws one column "Done" in place of the date columns.
- The List view reads them alone with `figures_only=1`. A figure looks past open / closed in the List view: `ws_channel_board_list_read()` reads the open tasks for Open, Due this week and Overdue, the done tasks changed in the last 7 days for Done, 500 a batch, as the List without a figure (#12453).
- Under 576 px they are one row that scrolls sideways.

## How is a column drawn?
- A column is a gray surface (`--pg-bg-1`, 16 px corner), 17rem to 34rem wide; under 768 px the columns scroll sideways, each `min(292px, 82vw)`.
- Head: the status's dot (in the column's tone when the channel made columns), the name, the count in a pill; with a work limit "7/5", amber (`.ws-cb-over`) when over. For who may change the channel's settings a ghost "⋯" column menu and "Add a column" (`workspace-channel-board-columns.md`). The line "Add a task…" at its foot (`workspace-board-column-add-line.md`). Each "Done" column keeps "n finished earlier".

## How is a card drawn?
- First line: the number, the repeat mark, a green check on a done card (gray title), the priority chip with a flag at the right ("Urgent" rose, "High" amber). The title, at most three lines.
- Then, outside "By status" (the other groupings, My Tasks), the column's name as a quiet chip; the labels as tone chips, three and "+n" (`workspace-task-labels-screens.md`); the fields marked "On the card" as one quiet line, on the channel's Board only (`workspace-task-fields-screens.md`).
- Cover first when the task has one and "Show covers" is on (`workspace-task-files-cover.md`).
- Last line: the due chip, the steps as "3/5" with a short bar, the notes' count, the paper clip with the files' count, the faces. The due chip's tone comes from `ws_channel_board_due_chip()` (pure): gray later, amber today and tomorrow, rose "n days late", green on a closed task; the card carries `due_tone` and `due_late`.
- 13 px corner; cover in `ws_tasks.cover_file_id`.

## What shows while a card is dragged?
- The card is lifted (`.ws-cb-lifted`: float shadow, turned 2 degrees). The column under the pointer shows its dashed drop place (`.ws-cb-slot`) by grouping: "Drop here: status becomes “name”" or "goes to “column”", "goes to <person>", "nobody on it", "due date becomes …", "no due date", "gets the label “name”", "no label". Moves: pointer, keyboard, the phone picker; a card dropped on "Nobody yet" loses every person on it, not only the column's one (#11743).
