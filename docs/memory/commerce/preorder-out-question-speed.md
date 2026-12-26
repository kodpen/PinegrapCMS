---
name: preorder-out-question-speed
description: How a list asks whether a pre-order is out (pg_preorder_out_lately()) on a shop with a million orders: the index on the lines' day (11.0.432), one answer a request, figures, which readers have no key
module: preorder
---

## What was slow?
- The question read every finished order of the last 365 days and its lines whenever no line matched: 0.5 to 3.2 s each time with 1.00 M orders and 1.72 M lines. One dashboard load asked it 8 or 9 times in three requests, seconds apart; Pack and the preview of a new pick wave once each.

## How is it asked now?
- The products first, as before, then the order lines by `idx_preorder_date` on `order_items.preorder_date` (step 11.0.432), and each line's order by its id (`STRAIGHT_JOIN` in `pg_preorder_lines_out_sql()`).
- An answer serves its request for 60 seconds (`PG_PREORDER_OUT_SECONDS`), as the screens pass a clock that goes on. A sale on pre-order in the same request forgets it.
- The answer is the same as before: a pre-order taken off by hand still counts by the lines sold on it (`preorder-ship-dates.md`).
- Before the upgrade adds the index the same query reads the lines once through: 0.3 to 0.5 s.

## What was measured?
- The lines' question, medians in ms, MariaDB 10.11 / MySQL 8.0, 128 MB buffer pool (2026-12-26):

| Shop | Before | Now |
|---|---|---|
| Never sold a pre-order, or long ago | 2,310 to 2,480 / 480 to 3,220 | 0.1 / 0.2 |
| Taken off by hand, sold 120 days ago | 2,080 / 2,600 | 0.2 / 1.5 |
| 9 of 10 lines have a day | 2,180 / 375 | 0.2 / 17 |
| 133,000 lines of recent orders wait, no older one | 2,380 / 630 | 210 / 230 |

- Both servers take the index in all of them, also with statistics from before the first pre-order. `(preorder_date, order_id)` would halve the last row and was not needed.
- The dashboard on the sandbox (MariaDB): 19.7 s, now 10.8 s, three questions; Pack 2.2 s, now 1.6 s; the pick wave preview 2.1 s, now 1.5 s.
- The step: 1.1 to 1.7 s; writes go on beside it, the longest waited 42 ms. A new line costs 0.001 to 0.002 ms more, its day 0.004 to 0.005 ms.

## Which readers have no key?
- `products.preorder_date` has none: the first half of the question (5 / 8 ms over 20,000 products, growing with the catalogue), and two passes of the general job once an hour (`pg_preorder_end_sql()`, `pg_preorder_access_none_close()`).
- `order_items.preorder_date` elsewhere only narrows lines already found by their order, address, product or the order's date. `pg_preorder_line_recent_sql()` joins the two dates by `OR`, so no index serves it.

Tests: `tests/preorder_out_question_test.php`, `tests/garden_centre_spring_hunt_test.php`.

Related: docs/memory/commerce/preorder-ship-dates.md, docs/memory/data/list-reader-indexes.md
