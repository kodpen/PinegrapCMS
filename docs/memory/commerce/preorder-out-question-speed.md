---
name: preorder-out-question-speed
description: How a list asks whether a pre-order is out (pg_preorder_out_lately()) on a shop with a million orders: the latest day ever sold kept in config_text, one answer a request, figures on MariaDB and MySQL
module: preorder
---

## What was slow?
- The question read every finished order of the last 365 days and its lines whenever no line matched: 0.5 to 3.2 s each time with 1.00 M orders and 1.72 M lines. One dashboard load asked it 8 or 9 times in three requests, seconds apart; Pack and the preview of a new pick wave once each.

## How is it asked now?
- The products first, as before. Then the latest pre-order day any line was ever sold with (`pg_preorder_day_sold_last()`): when it lies before the days asked about, no line can match and the lines are not read. Only otherwise is the exact question asked, starting at the lines.
- An answer serves its request for 60 seconds (`PG_PREORDER_OUT_SECONDS`), as the screens pass a clock that goes on. A sale in the same request forgets it.
- The answer is the same as before: a pre-order taken off by hand still counts by the lines sold on it (`preorder-ship-dates.md`).

## Where is the latest day kept, and why two rows?
- `config_text` `preorder_day_found`: what the lines had when they were read, once a site. `preorder_day_sold`: raised by `pg_preorder_line_store()` before the line gets its day, never lowered. One row would lose a sale made while the lines are read.
- The day is only an upper bound: a line cancelled or deleted leaves it too late, which costs the exact question, never a wrong answer.
- **A new writer of `order_items.preorder_date` must call `pg_preorder_day_sold_note()` first.** `tests/preorder_out_question_test.php` finds one that writes the column in a plain statement. After editing the lines by hand in the database, delete both rows.

## What was measured?
- Medians in ms, MariaDB 10.11 / MySQL 8.0, 128 MB buffer pool, 20,000 products (2026-12-26):

| Shop | Before | Now |
|---|---|---|
| Never sold a pre-order, or long ago | 2,310 to 2,480 / 480 to 3,220 | 5 / 9 |
| The first question of a site, once | the same | 340 / 320 |
| Taken off by hand, sold 120 days ago | 2,080 / 2,600 | 310 / 380 |
| Only recent orders wait (4,700 lines) | 2,290 to 2,490 / 2,790 to 3,220 | 340 / 460 |
| The product still has its day | 2.5 / 4 | 2.5 / 4 |

- The dashboard on the sandbox (MariaDB): 31 to 46 s, now 8.5 s, three questions; Pack 3.2 s, now 0.8 s; the pick wave preview 3.0 s, now 0.6 s.
- No index was added: one on `order_items.preorder_date` would only help the two rows at 0.3 to 0.5 s.

Tests: `tests/preorder_out_question_test.php`, `tests/garden_centre_spring_hunt_test.php`.

Related: docs/memory/commerce/preorder-ship-dates.md, docs/memory/commerce/to-ship-count-speed.md
