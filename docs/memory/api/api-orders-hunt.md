---
name: api-orders-hunt
description: Bug hunt of the Site API's orders as a team device uses them (2026-12-17, #15905): guarded status move, basket saved lines, marketplace note stamp, what read clean
---

## What did the hunt fix?
- POST /orders/{id} moving complete ↔ exported wrote the status with no condition: an order cancelled (refunded, stock back, customer mailed) between the read and the write became exported with its cancellation still set. The write now lands only on the status it was read with (`api_orders_update_sql()`), as the order list's quick edit, the exports and the Workspace write it; a miss answers 409 `order_changed` and writes nothing, notes included.
- GET /orders/{id} of a basket (status incomplete) listed the lines saved for later as items, though no total counts them and View Order hides them; the lines are read with `pg_order_item_active_sql()`.
- A marketplace note on an imported order (a line cancelled after it shipped or was invoiced, a cancellation the store could not carry out) changed `marketplace_notes` without moving `orders.last_modified_timestamp`, so GET /orders?modified_since= never handed the order out again. `mp_order_line_cancel_warn()` and the new `mp_order_note()` (includes/api/outbound/orders.php) move the stamp; `tests/order_touch_test.php` guards both.

## What read clean?
- Scopes: every order route asks `orders:read` or `orders:write`, granted only with the store on and Commerce rights (`api_owner_scopes()`); the panel narrows no order rows for the user role, so no row rule is missing. Card data never leaves (only the brand, `paid_with`).
- Money: every amount is an integer of minor units in the order's `currency` (the charged currency, else the base); a marketplace order is kept in its package's currency, and the notes' amounts come from the same pure functions as View Order's.
- Paging: keyset on the column and the id in all three listings, marked cursors, `include_count` over the same filters.
- Shipments: tracking numbers checked as the Workspace checks them, the list only replaces when sent, the carrier only fills an empty method code; labels refuse a marketplace-made label as the screen does.
- `php tools/check_api_schema.php` passes.

## What was left?
- Issue #15906: cancelling through `orders_update` may refund through the payment service (auto refund on), yet the route carries no `moves_money` mark, so a sign-in connection over MCP can do it. Needs the architect's call.

Related: docs/memory/api/api-order-marketplace-notes.md, docs/memory/api/api-endpoint-rules.md
