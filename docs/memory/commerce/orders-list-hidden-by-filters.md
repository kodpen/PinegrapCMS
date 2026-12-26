---
name: orders-list-hidden-by-filters
description: Orders list (view_orders.php): opens on every type; the line and links naming what the Type and Status filters hide; the empty screen with Add order (OL1)
module: order_list
---

## Which Type does the Orders list open on?
- Every type (`pg_order_list_default_type()` = `any`) when the session holds none: a counter sale or a marketplace order is never hidden by a filter nobody set. The Type filter stays.
- Owner (2026-12-02): poll 21, agent channel message 342. Before, the list opened on Online, and a first counter sale did not show on the list.
- The "To ship" menu count always counted every type; its link now lists what it counted.

## How does the list say what its filters hide?
- Three counts out of the figures query (`orders-over-years-speed.md`): the list's own joins and WHERE (dates, advanced filters), the quick and profit filters kept, Type off / Status off / both off, each order once. `pg_order_list_hidden_counts_sql()` says the same in a query of its own, for the tests. No new index.
- `pg_order_list_hidden_note($shown, $without_type, $without_status, $without_both)` picks the state; tests in `tests/order_list_hidden_test.php`.
- Rows shown and more hidden: a quiet line above the table, "N orders of these dates are hidden by the filters." ("One order …" for one).
- No row shown: the look's empty screen (`ws-empty-screen`, Design examples "Empty screen") stands in place of the table with the same line.

## Which links does the line offer?
- "Show all types" (`?type=any`) only when the list without Type has more rows; "Show every status" (`?status=any`) only when the list without Status has more.
- When neither alone adds rows but both together do: one "Show all types and statuses".
- The dates and the search live in the session, so each link keeps them.

## What when no order is in the dates?
- The empty screen "No orders in these dates" with "Add order" (`add_order.php`) for whoever may open the counter (`USER_MANAGE_ECOMMERCE`, the counter's gate).
- When a quick filter, the profit filter or an advanced filter narrowed the dates, it says "No order matches the filters" with no button: those filters are what to change.

Related: docs/memory/commerce/orders-list-quick-filters.md, docs/memory/commerce/orders-list-figure-strip.md
