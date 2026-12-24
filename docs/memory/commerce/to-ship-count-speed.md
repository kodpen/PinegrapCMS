---
name: to-ship-count-speed
description: Why the To ship count of the main menu and the quick filter counts of All Orders are cheap over 100,000 orders: which rows the SQL reads, in which order, and what keeps the answer equal to the pills
module: order_list
---

## Why was the first panel page slow in a shop with many orders?
- The main menu's To ship count reads every complete order of the shop, once a minute for each session, and All Orders counts four quick filters over its period. Each filter asked again whether every parcel of every order had gone, and MariaDB turned the `EXISTS` parts into reads of whole tables (#19369, PR #20247).

## How is it read now?
- To ship asks the cheap facts of a line first (quantity above the shipped quantity) and only then whether its parcel has gone and whether the rest was refunded or returned (`$waits` in `pg_order_list_quick_sql()`).
- Shipped, Delivered and Returned come from one number an order, `pg_order_list_quick_state_sql()`: 1 every parcel has reached that end, 2 all sent, 3 something is not sent. It is a scalar `MAX(CASE …)`, which the server does not turn into a whole-table read.
- `pg_order_list_quick_counts_sql()` works that number out once an order in a derived table and adds up the four counts outside it. Its `GROUP BY orders.id` keeps the server from merging the derived table and asking again for each count. To ship is asked only of the orders with 3.

## What does it save?
- 120,000 orders, MariaDB 10.11: To ship in the menu 880 ms, now 320 ms; the four counts over all years 8.1 s, now 1.5 s; over a year 1.9 s, now 0.43 s. MySQL 8.0: 2.7 s, now 1.6 s; 10.6 s, now 2.1 s; 2.8 s, now 0.63 s.

## What must a change to that SQL keep?
- The answer is the Shipping and Payment pills' (`order-shipped-from-facts.md`, `units-to-send.md`). A faster form is taken only when a test finds the same order ids by both forms: `tests/order_list_quick_test.php` keeps the former SQL and compares every filter over 600 seeded orders of every kind.
- A condition added to the To ship filter counts in the menu, the list and the counts at once: all three read `pg_order_list_quick_sql('to_ship')`.
- No index was added for it: the tables are read by the keys they have.

Related: docs/memory/commerce/orders-list-quick-filters.md, docs/memory/commerce/order-shipped-from-facts.md, docs/memory/commerce/units-to-send.md
