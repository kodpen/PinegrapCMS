---
name: order-export-filter-joins
description: The order exports read their order ids with DISTINCT while a product name or shipping filter joins order_items or ship_tos, so no row is written twice (PR #5210)
---

## Why can an export filter repeat rows?
- The Orders screen's product name filter joins `order_items` and the shipping filters (and the ship date) join `ship_tos`: one row per item or recipient of an order.
- The list query groups by `orders.id`; the exports (multiple files: orders, ship_tos, order_items, tracking numbers; single file) did not, so an order with two items matching the product name, or a multi-recipient order under a shipping filter, came out twice in each CSV (and an item once per recipient).

## How is it kept to one row?
- `pg_order_export_sql()` (`includes/fn/order_export.php`) reads the ids of the filtered orders with `DISTINCT` while one of the joins is set (no temporary table without a join). The multiple files' recipients and items are read with the same filter, so they hold only the matching ones, once each.
- `tests/view_orders_export_distinct_test.php` checks that every list query of `view_orders.php` with one of the joins collapses its rows (`DISTINCT` or `GROUP BY`); the exports are in `tests/order_export_test.php`.
