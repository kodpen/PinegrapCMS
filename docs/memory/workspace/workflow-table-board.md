---
name: workflow-table-board
description: Board view of a workflow table (T2, #2994): rows as cards by a status column via the channel board's mountSource(); a move writes the status cell with ws_wtable_row_update()
---

## Where is the board, and what draws it?
- `workspace_wtables.php?id=N&view=board&by=COL`: "Board" is in the head's view switch while the table has a status column with choices (`workflow-tables-screen-bar.md`); more than one status column gives a "Group by" choice. `by` not a status column → the first one (`ws_wtable_board_column_id()`).
- The cards are drawn by `assets/js/workspace_board_channel.js` (the channel Board tab), not a second board: `PGWsChannelBoard.mountSource(pane, source)` with `source.load({all})`, `move(item, drop)`, `open(item)`, `texts`. A source board draws no toolbar of its own and, since the tables screen does not load `workspace.js` (no `PGWsKit`), brings a small kit (elements, select, toasts through `pgToast`). `mount()` for channels is unchanged.
- Card kind `row`: `#position`, title = first filled text cell (else "Row n"), up to three other filled cells as lines. A column carries its choice colour on its icon.

## How is the board read?
- `GET …&board_json=1&by=COL[&all=1]` answers `ws_wtable_board()` (pure, `includes/workspace/wtable_board.php`): one column per choice in the column's order, then "No status" for rows with no or a removed choice (shown only when a row is in it). 100 cards a column (`WS_WTABLE_BOARD_CARDS`), `more` counts the rest; the component's "more" button reads with `all=1`. The whole table is read (`ws_wtable_rows()`, bounded by the 5000-row limit).
- `held` is every row of the column: its head and the phone's column select count it (#18900; before, they counted the cards, 100 at most). In the script it is `column.rest`, kept out of "Show more" of the tasks (`partNode()`).

## Does the board keep the filter?
- Yes (#16037; before, the head hid "Filter" on the Board and the board read every row, so a filtered table showed all rows with no sign). The read carries the query bar's `q`, `join`, `sort`, `dir`; `ws_wtable_board_rows()` keeps the rows the filter keeps before `ws_wtable_board()` groups them, so a column's count is the rows shown. A query that does not fit the table: every row, and the warning line under the head.
- The board has no order of its own (cards in the table's order), so the query bar's sort orders the cards inside each column.
- The view switch, "Group by", the filter box (hidden `view=board&by=`), its tags and Clear keep the query both ways; the card head reads "N of M rows" with conditions; the Download entries keep the filter on the Board too.
- A move is written as before; a card that no longer passes leaves on the board's next read (it reads after every move). "New row" still goes to the table view's row form.

## How is a move written?
- POST `wt_action=row_status` (token, `wt_table`, `wt_column`, `wt_row`, `revision`, `value`) answers JSON `{ok, message}`. `ws_wtable_board_move_input()` gives only the status cell (`null` for "No status") on the card's revision; `ws_wtable_row_update()` lays it over the other cells and keeps the rights, the 409 `changed_meanwhile` and the `workspace.wtable.row.updated` event. The board reads again after every move, refused or not.
- Only an editor (edit+) can drag; a viewer sees the cards. Opening a card goes to the table view's row form (`&row=M`).
- Tests `tests/workspace_wtable_board_test.php`.
