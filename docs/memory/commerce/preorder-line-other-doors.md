---
name: preorder-line-other-doors
description: Which doors that write order lines keep the day of a product's pre-order (marketplace import, counter, exchange, renewal, form fee), and when an imported line gets it (#23511)
module: preorder, order_completion
---

## Which doors write a placed order's lines?
- Through `pg_order_complete_lines()`, which stores the day (`pg_preorder_line_store()`): the site's checkout, the counter sale and `POST /orders` (the line waits for its hand-over, `counter-sale-preorder.md`), an exchange order and an order sent again, a subscription renewal, a form's fee.
- By itself: the marketplace import alone, `mp_order_write()` (`includes/api/outbound/orders.php`).
- No door adds a line to a placed order, and none reads orders from a file.

## When does an imported line get the day?
- Before `mp_order_take_stock()`, with the day of the import (`pg_preorder_today()`), and only while the package is still the shop's to prepare (`mp_order_stage()` is `open`). A package that already left waits for nothing, as with the proof mark.
- Before #23511 it got none. On a sandbox (2026-12-29), product 30 days ahead: the order was offered to pick at once, and Pack named no day (an untracked product read as in the shop). View Order had no pre-order note, and the sale was not counted against "How many may be pre-ordered".

## What else follows from the day?
- The sale counts against the limit, so the import calls `pg_page_cache_order_sold()`: cached pages stop offering a pre-order that the marketplace sold out.
- The buyer gets no "Your pre-order is out" e-mail: a marketplace order has no account, and `pg_preorder_order_open()` then tells the staff.

## What stays different from a web order?
- "Mark as shipped" is offered on a waiting marketplace order: `pg_units_parcel_short()` leaves these orders out on purpose, their parcels go as the order says.
- The marketplace's own dispatch deadline goes on while the order is out of the pick waves; the shop is told of the order once, by the new order notification.

## Are lines stored before changed?
- No. An open marketplace order imported earlier has no day and stays offered to pick.

Tests: `tests/marketplace_preorder_day_test.php`.

Related: docs/memory/commerce/product-preorder.md, docs/memory/commerce/marketplace-order-import.md, docs/memory/commerce/preorder-limit.md
