---
name: workspace-channel-board-done-figure
description: Board tab: "Done in the last 7 days" pressed in By person, By date or By label shows its finished tasks (#14997, PR #15054); By date draws one Done column
---

## What does the done figure show outside "By status"?
- Architect (2026-12-11): the figure shows its tasks in every grouping; it never switches the grouping and is offered everywhere. Why: a figure "narrows both views to its tasks", and an empty board under a figure that reads 1 broke that.
- "By person" and "By label": the finished tasks the figure counts stand in their person's and label's columns, placed as an open task is ("Nobody yet", "No label").
- "By date": Overdue, Today, This week, Later and No due date are about work still to do, so with the figure pressed one column "Done" (`date:done`, no drop place, no "New task in this column") holds the figure's tasks in their place; the second press brings the date columns back.
- Without the figure the three groupings hold open tasks only, as before.
- The panel's `ws_channel_board` and `GET /workspace/channels/{id}/board` answer the same (both build on `ws_channel_board()`).

## Where is it built?
- `includes/workspace/channel_board.php`, pure: `ws_channel_board_grouped_cards()` (open cards, or the finished ones under "done"), `ws_channel_board_person_columns()`, `ws_channel_board_date_columns()`; "By label" feeds the same cards to `ws_channel_board_label_columns()` (labels.php).
- Before PR #15054 (issue #14997) the three groupings read only `$open`, which the done figure had already emptied.

## Where is it tested?
- `tests/workspace_channel_board_done_figure_test.php`: each grouping with and without the figure.
