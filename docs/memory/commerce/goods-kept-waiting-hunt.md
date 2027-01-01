---
name: goods-kept-waiting-hunt
description: Bug hunt of goods kept for orders that wait (2026-12-31, PR #23982): goods in parts and at two places, one of the orders refunded, cancelled, restored, deleted or handed over meanwhile
module: stock_waiting, stock_sales, preorder
---

## How was it tried?
- On a sandbox a random walk ran the program's own functions, some 2,000 products with 6 to 16 steps each: sales on the site and at the counter, one and two lines, sets of two, goods in, a refund by lines, cancel, restore, hand-over, sending, a deleted order, a marketplace's drop, with two locations also a transfer and closing one to sale.
- After each step: no unit lost or made, nobody waits while a unit is on sale at their place, no line holds more than it needs, the sold-out mark, a set's stock, and "To hand over" in the list against View Order.
- Three processes on the same twelve orders at once: no unit lost.

## What was fixed? (PR #23982)
- A pre-order of three, one refunded before the goods came, took two and went on waiting for its day: no pick wave, no automatic label, not under To ship. `pg_preorder_line_waits_sql()` counts the refund now.
- The units of a deleted order went on open sale past the orders that wait, and ended the pre-order.
- A unit a marketplace dropped did the same, and was taken from the units that stay on the line although those were short (`pg_stock_dropped_put_back()`).
- A line refunded whole before sending counted among the goods of its address: a buyer whose pre-order had not left was offered its return, and a refunded later pre-order gave its day to the right of withdrawal and to the delivery note's row.

## What was clean when tried?
- Oldest order first, also after a restore; each place gives to its own orders alone; a closed place gives nothing until it is opened.
- A part refund, a cancel and a restore in any order; a hand-over between two deliveries.

## What was left?
- View Order says "Taken from stock: 2 of 3" when the third was refunded before the goods came: #23994.
- A counter sale of two with one in the stock keeps nothing for the second: #23995, needs a decision.
- An order at a place without goods reads "on back order" once another place has some: the pre-order is over for the product, not for a place.
- Not tried: the product feeds, a real marketplace, the delivery note. The ERP's purchase invoice and stock count: `shop-new-year-untried-hunt.md`.

Tests: `tests/goods_kept_waiting_test.php`, `tests/preorder_address_left_test.php`.

Related: docs/memory/commerce/arrived-goods-waiting-orders.md, docs/memory/commerce/cancelled-order-restored-hunt.md, docs/memory/commerce/counter-hand-over-hunt.md
