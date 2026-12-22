---
name: workspace-channel-board-over-limit
description: A channel with more tasks than its Board reads at once (500) - figures and column counts read in SQL, "Show more" per column, List view in batches, the Timeline's line (#17957)
---

## What does a person see in a channel with more than 500 tasks?
- The four figures and each column's number count every task. A column with more tasks than cards says "50 of 340 tasks" at its foot with a "Show more" button, 200 cards a press; the List view says the same under its rows, 500 a press; the Timeline under its bars, for all columns at once.
- Symptom before #17957: Board, List and Timeline ended at 500 tasks without a word and the figures counted the rows read.

## How is the board read then?
- `ws_channel_board()` first reads up to `WS_CHANNEL_BOARD_READ_LIMIT` as for any channel. Only when that read is full, `ws_channel_board_whole_columns()` counts in one query (`ws_channel_board_tally()`) and each column holding more than was read gets the ids of its own first cards in the drawn order (`ws_channel_board_column_ids()`), at least 50 (`WS_CHANNEL_BOARD_COLUMN_CARDS`) or the number in the request's `rows` (column key => cards). A smaller channel asks no extra query.
- Each column answers `total`; `more` stays "finished earlier" of Done. The screen keeps `total - items` as `column.unread`, so the count follows a card moved in or out.

## What must stay the same in two places?
- `ws_channel_board_figure_sql()`, `ws_channel_board_date_sql()` and `ws_channel_board_column_sql()` are the SQL twins of the PHP rules that place a card read (`ws_channel_board_card_figures()`, `ws_channel_board_date_bucket()`, the column builders); `ws_channel_board_column_ids()` is the twin of `ws_channel_board_compare()` and `ws_board_place_order()`. Change both together.
- A row of `ws_channel_stages()` carries no `channel_id`; `ws_tasks_stage_sql()` needs it.

## How do the reader's rights hold?
- Every batch goes through `ws_tasks_list()` (cards by id: `ws_channel_board_tasks_by_id()`), which drops what the reader may not see. The SQL counts are read only after `ws_can_read_channel()`: in a channel one reads, every live task is visible.

## How does the List view go on?
- `ws_channel_board_list()` answers `tasks`, `total` and `after`; `ws_channel_tasks` takes that `after` back. The figures "Due this week" and "Overdue" bound the read by due date. After a task changed, the screen reads as many batches again as were open.

## Tests
- `tests/workspace_channel_board_over_limit_test.php`: 1,460 tasks on an in-memory SQLite copy, every grouping, own columns, the batches, a stranger.

Related: docs/memory/workspace/workspace-channel-board-list-read.md, docs/memory/workspace/workspace-channel-board-look.md
