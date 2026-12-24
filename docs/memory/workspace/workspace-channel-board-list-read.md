---
name: workspace-channel-board-list-read
description: What a channel's Board tab reads (Board, figures, List) and the Tasks tab of a room without a board: 500 tasks at a time, "Who", "Only mine" and "Label" as conditions of the read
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
- One field of the channel at a time, of the types status (a choice), checkbox (Ticked, Not ticked) and person (a person, Nobody), as a condition of the same read, in Board and List.

## What is left?
- Nothing for a channel's own views: past 500 tasks they count them all and show more on a press (`workspace-channel-board-over-limit.md`).

## Where is it tested?
- `tests/workspace_channel_board_list_read_test.php`: a list longer than 200 and than 500, each filter, the query count.
- `tests/workspace_channel_board_read_test.php`: the Board's columns and figures at 100 and at 560 tasks, each filter, the query count.

Related: docs/memory/workspace/workspace-channel-board-tab.md, docs/memory/workspace/workspace-tasks-view-counts.md
