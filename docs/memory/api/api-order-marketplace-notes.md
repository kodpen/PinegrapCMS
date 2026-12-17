---
name: api-order-marketplace-notes
description: marketplace_notes on GET /orders/{id} (#15486): the marketplace package notes View Order shows (map note, warned and dropped lines) for a team device client
---

## What does GET /orders/{id} answer of a marketplace order's notes?
- An order with type `marketplace` carries `marketplace_notes`: one entry a `marketplace_order_map` row with something to say (`mp_line_cancel_order_notes()`), an empty list when none has. Scope `orders:read`.
- Each entry: `note` (the row's `last_error`, '' for none), `warned` (`name`, `quantity`, `amount`, `as` shipped or invoiced) and `dropped` (`name`, `quantity`, `amount`). Amounts in minor units.
- `warned`: lines cancelled on the marketplace after the order was shipped or invoiced; they stay on the order and need action on the marketplace. `dropped`: lines cancelled after the import, which left the order.
- The key is absent on every other order and on GET /orders (the list). A client tells a site that answers it by the key; without it, it shows the order as before.
- A new note moves the order's `modified_at` (`mp_order_line_cancel_warn()`, `mp_order_note()`; a dropped line already rewrote the totals with the stamp), so GET /orders?modified_since= hands the order out again (#15905).

## Where is it built?
- `api_order_marketplace_notes()` in `includes/api/resources/orders.php`, pure, over `mp_line_cancel_order_notes()`; called from `api_order_full()`. Amounts come from `mp_line_cancel_amount()` and `mp_line_cancel_dropped_amount()`, the same as the panel's notes (`mp_line_cancel_notes()`).
- No wording is answered: the client words them as the panel does ('Marketplace note', 'Cancelled on the marketplace, still on this order', 'Cancelled on the marketplace after the import').
- Tests: `tests/api_order_marketplace_notes_test.php`.

Related: docs/memory/commerce/marketplace-order-line-cancel.md
