---
name: cash-on-delivery-goods
description: Which order hands goods over and can be cash on delivery (pg_order_hands_over()): a line with a recipient, or with shipping switched off the kind of product; what an order without goods reads
module: cash_on_delivery, returns
---

## When does an order hand goods over?
- Architect (2026-12-24, #19405): with shipping on, one line with a recipient (`order_items.ship_to_id` > 0) decides, a pickup place too. With shipping off there are no recipients, so the product decides, by `pg_return_counter_goods()` (`counter-sale-returns.md`).
- One reader: `pg_order_hands_over($order_id)`, for a cart too, and `pg_order_hands_over_sql()` (`includes/fn/cash_on_delivery.php`). A line saved for later does not count.
- A new kind of product that hands nothing over is placed in `pg_return_counter_no_goods_columns()` (`includes/fn/returns.php`) alone; the pure rule and its SQL twin both read it.

## What does an order without goods read (a download, a ticket)?
- "Awaiting bank transfer"; no texted code, no collection, the bank account is told, and the unpaid transfer sweep takes it. A booking's deposit reads "Payment on arrival" instead, and stays out of the sweep while the booking stands.
- Before, it read "Payment on delivery" and was never cancelled. One placed before the change reads as a transfer now, and the sweep counts its days from the order date.

## What is open?
- With shipping off, a buyer who collects and pays by transfer still reads as paid on delivery while the `cod_code` event is on.

Tests: `tests/cod_status_and_cancel_test.php`, `tests/returns_counter_sale_test.php`.

Related: docs/memory/commerce/cash-on-delivery.md, docs/memory/commerce/cash-on-delivery-unpaid-state.md, docs/memory/commerce/counter-sale-returns.md
