---
name: orders-to-ship-count-speed
module: order_list
description: How the menu's "To ship" number is counted fast on a shop with a million orders: what the query reads first, and the figures on MySQL and MariaDB
---

## What makes the count fast?
- The menu's count and the Orders list's quick filter "To ship" are one condition, `pg_order_list_quick_sql('to_ship', …)`. It is written so that the database rules out the orders long done before it asks an order's lines, parcels and refunds.

Related: docs/memory/commerce/orders-list-quick-filters.md, docs/memory/ui/main-menu-counts.md
