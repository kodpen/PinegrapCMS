---
name: workspace-channel-board-list-read
description: What a channel's Board tab reads (Board, figures, List) and the Tasks tab of a room without a board: 500 tasks at a time, "Who", "Only mine", "Label" and "Field" as conditions of the read
---

## What does the List read?
- `ws_channel_tasks` calls `ws_channel_board_list()` (`includes/workspace/channel_board.php`): `status`, `q` (title search), `priority`, `person` (0 all, -1 nobody, a user id), `mine`, `label` (0 all, -1 none, a label id) and `figure`.
- `WS_CHANNEL_BOARD_READ_LIMIT` (500) tasks a batch, with a figure pressed or not (`ws_channel_board_list_read()`), in the order of `ws_tasks_list()`.

## What does the Board view read?
- `ws_channel_board_tasks()` (same file) reads the same 500 tasks first for the columns and the four figures above them, in the panel and in `GET /workspace/channels/{id}/board`; a full read adds the tasks finished lately, under the same filters (`workspace-channel-board-look.md`).

## Where do "Who", "Only mine" and "Label" narrow it?
- In the read: `people` (`ws_tasks_person_sql()`) and `label` (`ws_tasks_label_sql()`) of `ws_tasks_filters_sql()`, in both views; never picked out of the rows afterwards. Only the figure is picked out of the rows read (`ws_channel_board_list_figure()`, on the Board `ws_channel_board_figure_filter()`).
- `person` and `mine` together keep the tasks both are on, as the board and its figures do (#11743).
- Before issue #17649 the List ended at 200 tasks, and a person's, the reader's own or a label's tasks past them were missing though the Board had them.
- Before issue #17682 the Board and its figures picked the three out of the first 500 tasks, so those a filter named past them were missing.

## How does "Field" narrow it?
- `field` (a field id) and `field_value` narrow both views by one field: a status by a choice's key, a checkbox by 1 / 0 ("Ticked", "Not ticked"), a person by a user id or -1 ("Nobody"). `ws_task_field_filter_check()` checks, `ws_tasks_field_sql()` (`task_fields.php`) is the condition.
- "Not ticked" and "Nobody" find the tasks that never held a value too; "Nobody" also those of a deleted account ("Former member" on the card). A disabled account keeps its name on the card and is not "Nobody".
- The value is cut out of `ws_tasks.fields` with `SUBSTRING_INDEX()`, no JSON function: 20,000 tasks in a channel read in 0.04 s on MariaDB 10.11, 0.14 s at most on MySQL 8.0, by `idx_channel`.
- A field or choice deleted while it is set narrows nothing: the board answers `field_kept` false and the toolbar drops it (`fieldsOffered()`). `filter_fields` are the fields offered; none, no control. Nothing keeps it between visits.
- The control is `PGWsTaskFields.filter()` in the "Filter" box, its list opened inside the box; its people are those of "Who".
- `GET /workspace/tasks` and `GET /workspace/channels/{id}/board` take the same two, and refuse (422) an unknown field, another type or a value it does not take. The share link's board takes no filter.

## What is left?
- Nothing for a channel's own views: past 500 tasks they count them all and show more on a press (`workspace-channel-board-over-limit.md`).

## Where is it tested?
- `tests/workspace_board_field_filter_test.php`: a field's values, its SQL, the control.
- `tests/workspace_channel_board_list_read_test.php`: a list longer than 200 and than 500, each filter, the query count.
- `tests/workspace_channel_board_read_test.php`: the Board's columns and figures at 100 and at 560 tasks, each filter, the query count.

Related: docs/memory/workspace/workspace-channel-board-tab.md, docs/memory/workspace/workspace-tasks-view-counts.md
