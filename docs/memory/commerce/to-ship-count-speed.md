---
name: to-ship-count-speed
description: How the To ship count and the quick filter counts of All Orders are read over a million orders: which rows, in which order, the figures, why it still takes seconds and why no index helps
module: order_list
---

## Why was the first panel page slow in a shop with many orders?
- The main menu's To ship count read every complete order of the shop, once a minute for each session, and All Orders counts four quick filters over its period. Each filter asked again whether every parcel of every order had gone, and MariaDB turned the `EXISTS` parts into reads of whole tables (#19369, PR #20247).

## How is it read now?
- To ship asks a line in this order: quantity above the shipped quantity, whether its parcel has gone, then the refunds, returns and pre-orders (`$unsent` in `pg_order_list_quick_sql()`). The order is held by a `CASE`: joined by `AND`, MySQL asked the refunds of every line first (16 s over a million orders, #21092).
- The menu's count starts at the lines, not at the orders (`to_ship_line`, the same parts, in `pg_order_to_ship_menu_sql()`): only the orders of unsent lines are read. A date limit beside it makes MariaDB start at the orders again (7 s), so the older orders' line (`ui/dashboard-older-waiting.md`) reads the list's condition.
- Shipped, Delivered and Returned come from one number an order, `pg_order_list_quick_state_sql()`: 1 every parcel has reached that end, 2 all sent, 3 something is not sent. It is a scalar `MAX(CASE …)`, which the server does not turn into a whole-table read.
- The list's counts come out of its figures query (`orders-over-years-speed.md`); `pg_order_list_quick_counts_sql()` is the tests' measure for them. It works that number out once an order in a derived table and adds up the four counts outside it. Its `GROUP BY orders.id` keeps the server from merging the derived table and asking again for each count. To ship is asked only of the orders with 3.

## What does it save?
- 120,000 orders, MariaDB 10.11: To ship in the menu 880 ms, now 320 ms; the four counts over all years 8.1 s, now 1.5 s; over a year 1.9 s, now 0.43 s. MySQL 8.0: 2.7 s, now 1.6 s; 10.6 s, now 2.1 s; 2.8 s, now 0.63 s.
- 1.00 M orders, 1.72 M lines, 128 MB buffer pool, 6,272 waiting (#21092): the menu 15.8 to 16.7 s, now 2.6 to 3.0 s on MySQL 8.4; 4.9 to 5.4 s, now 3.7 to 4.4 s on MariaDB 10.11. With 93,923 waiting: 15.9 to 16.8 s, now 4.0 to 4.3 s; 5.5 to 6.0 s, now 5.1 to 5.3 s.
- The same condition over all years (the list, the older orders): MySQL 14 s, now 4 s; MariaDB 5 s as before. Over the last 30 days it was and is 0.1 to 0.2 s.

## Why is it not under a second?
- Every unsent-looking line (1.26 M: a line sent by its parcel keeps shipped quantity 0) is looked up among 0.8 M parcels; that alone is 1.9 s on MySQL, 3 s on MariaDB. Covering indexes on both tables gave nothing (3.0 s and 4.1 s): the lookups cost, not the reads.
- What did: a stored mark of the orders with an unsent line, tried as a side table: 0.6 s on both with 6,272 waiting, 2.0 to 2.5 s with 93,923. It is not built.
- So one request a minute counts for the whole site and nobody waits for it (`ui/main-menu-counts-kept.md`). Ten page views at once, MariaDB: one of 3.4 s, nine of 0.03 to 0.06 s; before #21214 each counted, 37 to 41 s each.

## What must a change to that SQL keep?
- The answer is the Shipping and Payment pills' (`order-shipped-from-facts.md`, `units-to-send.md`). A faster form is taken only when a test finds the same order ids by both forms: `tests/order_list_quick_test.php` keeps the former SQL and compares every filter over 600 seeded orders of every kind.
- A condition added to the To ship filter counts in the menu, the list and the counts at once: all three read `pg_order_list_quick_sql('to_ship')`.
- No index was added for it: the tables are read by the keys they have.
- SQLite's parser, which the tests use, overflows ("parser stack overflow") when the counts query nests much deeper.

Related: docs/memory/commerce/orders-list-quick-filters.md, docs/memory/commerce/order-shipped-from-facts.md, docs/memory/commerce/units-to-send.md
