---
name: to-ship-count-speed
description: Why the To ship count of the main menu and the quick filter counts of All Orders are cheap over 100,000 orders: which rows the SQL reads, in which order, and what keeps the answer equal to the pills
module: order_list
---

## Why was the first panel page slow in a shop with many orders?
- The main menu's To ship count reads every complete order of the shop, once a minute for each session, and All Orders counts four quick filters over its period. With 120,000 orders the count took 1.3 to 1.8 s and the four counts over all years 5.8 s (#19369).

## What must a change to that SQL keep?
- The answer of `pg_order_list_quick_sql()` is the Shipping and Payment pills' (`order-shipped-from-facts.md`, `units-to-send.md`). A faster form is taken only when a test finds the same order ids by both forms over orders of every kind.
- No index was added for it: the tables are read by the keys they have.

Related: docs/memory/commerce/orders-list-quick-filters.md, docs/memory/commerce/order-shipped-from-facts.md, docs/memory/commerce/units-to-send.md
