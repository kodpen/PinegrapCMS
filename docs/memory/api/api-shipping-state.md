---
name: api-shipping-state
description: shipping_state on GET /orders, GET /orders/{id} and each shipment: the panel's Shipping pill as a fixed value, its values, null, and what it costs on a page of 250 orders
---

## What does shipping_state say?
- `not_shipped`, `partially_shipped`, `shipped`, `delivered`, `returned` (every parcel came back): the word of the panel's Shipping pill, read only. `null` where the panel draws no pill: nothing goes to an address (a counter sale, a download), a cancelled order of which nothing left, a shipment without a line.
- (#21454) On the order, in the list and alone, and on each shipment for its own address. MCP reads it with the order. No filter by it.
- The rule is `pg_order_view_states()` (`commerce/order-shipped-from-facts.md`), read for many orders at once by `pg_orders_shipping_states()`; `api_order_shipping_state()` writes the fixed value.

## Why is it there?
- Architect (2026-12-26): without a field a client works the state out from the parcels, and "has a parcel" is the rule that was wrong: a parcel may hold 36 of 60.

## What does it cost on a page?
- 250 orders of a shop with 100,000: 6 ms more (MariaDB 10.11), three reads and the refunds for the whole page. So the list carries it.
- `api_order_present()` reads nothing itself: its caller puts `shipping_word` on the row, a page by `api_orders_shipping_states()`, one order by `api_order_row_shipping()`. The storefront shows no state and puts none.

Tests: `tests/partially_shipped_words_test.php`.

Related: docs/memory/api/api-orders-list.md, docs/memory/commerce/order-shipped-from-facts.md
