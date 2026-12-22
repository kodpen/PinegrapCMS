---
name: workspace-channel-board-list-read
description: What the List view of a channel's Board tab and the Tasks tab of a room without a board read: up to 500 tasks, with "Who", "Only mine" and "Label" as conditions of the read
---

## What does the List read?
- `ws_channel_tasks` calls `ws_channel_board_list()` (`includes/workspace/channel_board.php`): `status`, `q` (title search), `priority`, `person` (0 all, -1 nobody, a user id), `mine`, `label` (0 all, -1 none, a label id) and `figure`.
- Up to `WS_CHANNEL_BOARD_READ_LIMIT` (500) tasks, with a figure pressed or not (`ws_channel_board_list_read()`), in the order of `ws_tasks_list()`.

## Where do "Who", "Only mine" and "Label" narrow it?
- In the read: `people` (`ws_tasks_person_sql()`) and `label` (`ws_tasks_label_sql()`) of `ws_tasks_filters_sql()`; never picked out of the rows afterwards. Only the figure is picked out of the rows read (`ws_channel_board_list_figure()`).
- `person` and `mine` together keep the tasks both are on, as the board and its figures do (#11743).
- Before issue #17649 the List ended at 200 tasks, and a person's, the reader's own or a label's tasks past them were missing though the Board had them.

## What is left?
- Past 500 tasks neither the List nor the Board says that there are more.
- The Board view (`ws_channel_board_tasks()`) still picks "Who", "Only mine" and "Label" out of its 500 rows (issue #17682).

## Where is it tested?
- `tests/workspace_channel_board_list_read_test.php`: a list longer than 200 and than 500, each filter, the query count.

Related: docs/memory/workspace/workspace-channel-board-tab.md, docs/memory/workspace/workspace-tasks-view-counts.md
