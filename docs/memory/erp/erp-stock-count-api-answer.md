---
name: erp-stock-count-api-answer
description: What the ERP API says of a stock count's line: difference is the change the apply made, difference_value its value at the average cost, kept_for_orders the pieces orders hold on an open count
---

## What is `difference` in `GET /erp/stock-counts/{id}`?
- The change the apply made, the figure of the Difference column on the count's screen; both read `erp_stock_count_line_change()` (`includes/erp/stock_count_screen.php`). `stock_before` + `difference` is the stock the apply left.
- With stock locations it is what the stock history says was written (`erp_stock_count_moved()`); for a count older than that history, what the apply asked for (`erp_stock_count_target()`).
- null before the apply, and where the screen shows a dash: a product that tracks no stock now or became a bundle, with no move kept.
- Symptom (#20117): it was counted less `stock_before`. 10 on the shelf, 6 of them held by orders, stock 4, counted 9: the apply set 3 and the answer said +5 instead of -1.

## What is `difference_value`?
- The Value column: the difference at today's average cost (`erp-stock-count-value.md`), signed, in minor units of `currency`, the books' currency. null while `difference` is null and for a product without a known cost, never 0 for the latter; an unchanged line with a cost gives 0, where the screen writes a dash.
- Who sees it: every reader of the route. `erp:read` already gives costs on `/erp/stock/moves` (`unit_cost`) and `/erp/stock-plan` (`dead_value`); there is no narrower cost right.

## What is `kept_for_orders`?
- On an open count, the pieces orders waiting to be sent or for their payment hold now (`pg_stock_count_held()`), which applying keeps out of the stock. null on a line counted before the stock at the scan was kept (applying sets its counted figure) and on a line applying leaves alone.
- null once the count is applied: the number held at that moment is not stored, and the screen names none either.

## What of a product deleted since?
- Its line stays, last, with `sku`, `name` and `stock_now` null and the figures of the screen's "Deleted product #" row (`erp_stock_count_gone_row()`). Applying leaves it out.
- `line_count`, the rehearsal's `lines` (X-Dry-Run) and the "of N product(s)" of the log and the screen's message count it, as the list does (#20232: 299 beside a list that said 300).
- Deleted while the count was open: the apply writes `scan_stock` = `counted` on its line, so the applied count shows a change of 0 (it showed +2 for 12 counted against 10). A count applied before #20178 keeps the wrong figure: nothing tells it from a product found at stock 0.

## How many queries does the answer take?
- A fixed few and one per 500 lines, never one a line: a large shop's count has thousands. The costs come in one read (`erp_stock_count_costs()`), not from `erp_stock_cost()`.

## What of the event `erp.stock_count.applied`?
- It carries `line_count` and `changed`, no difference; `changed` counts the products whose stock the apply moved.

Tests: `tests/erp_stock_count_api_answer_test.php`.

Related: docs/memory/erp/erp-stock-count.md, docs/memory/erp/erp-stock-count-held-units.md, docs/memory/erp/erp-stock-count-value.md
