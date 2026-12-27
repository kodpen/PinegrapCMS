---
name: assistant-bulk-refused-rows
description: The refused rows of a bulk card of tasks or plan items: named by the record's number, drawn for the asker under "Not proposed", asked about again at each drawing
---

## How is a refused row named?
- By the task's number alone where the asker does not reach the record (`ws_bulk_work_reach()`, asked before anything is read of it), a plan item by the words "Plan item" (`ws_bulk_work_unreached()`). A record that is not there gives the same row and the same sentence. The error when no row is left ("None of these rows may be proposed") uses the same name.
- A row refused for another reason keeps its title: the asker reaches that record.
- In a hand-over (`operation` `hand_over`) an id out of reach is a refused row too.

## Who sees it on the card?
- The asker, marked "Not proposed" with the reason, while at least one row of the change itself is drawn. Another reader of the card does not get it. Rows of orders are drawn by `ws_bulk_orders_rows_for()`, for whoever may see orders.

## What is kept of it?
- `snapshot.sample`: `row` 0, `state` `refused` and `about`, the record's id. `ws_bulk_work_refused_for()` asks about it again at each drawing.
- A row of an update kept without `about` is drawn by its number alone. A new record's row is the asker's own words and stays as it is.

## Where is it tested?
- `tests/workspace_bulk_work_refused_test.php`. PR #22168.

Related: docs/memory/workspace/assistant-bulk-work.md
