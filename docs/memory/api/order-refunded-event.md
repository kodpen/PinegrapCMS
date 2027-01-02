---
name: order-refunded-event
description: The webhook event order.refunded: every booking of money given back on an order and, below 0, money that came back; its fields, who sends it, why it is sent once, what it leaves out (#24148)
module: order_refund_event
---

## How does a program follow the money given back on an order?
- By `order.refunded` alone: one event for each booking on `orders.refunded_amount`. The sum of its `amount` values is the order's `refunded_amount` (`GET /orders/{id}`). `order.return.refunded` tells the same money of a return's refund and stays as it was; the two are not added.
- Fields: `id` (the order's), `order_number`, `amount` (this booking, minor units), `refunded_amount` (after it), `return_id` (null without a return), `items` [{order_item_id, quantity}], empty for a refund by amount. No customer data.
- Money that came back to the shop later: the same event, `amount` below 0, with the lines of its refund. "Send It Again" tells it once more above 0.

## Who sends it?
- `pg_order_refund_announce()` (`includes/fn/order_refund_event.php`), called by every function that changes the column: [[order-refunded-amount-writes]] lists them. `tests/order_refunded_event_test.php` fails for a writer that does not announce.
- After COMMIT, while the order's payment refund lock is still held: `refunded_amount` is then the one this booking left, and events are queued in the order of the bookings. The call only queues rows.
- Once per booking: it stands behind the same conditional write as the booking, so a second press, or a second message of the service about the same refund, tells nothing.
- A return's refund tells its payment part alone; the part gift cards paid is not in `refunded_amount`.

## What does it not tell?
- What is not in `refunded_amount`: the payment a cancellation voids whole (`order.cancelled` says `refund_status` refunded; that void failing later has no event either), a cancelled order marked as refunded by hand, a part paid by gift card or store credit.
- A payment recorded as arrived or taken back: [[events-what-is-left-out]].

## Can a flow start on it?
- No: it is a webhook event only, not in `pg_event_workspace_events()`. A flow starts on `order.return.refunded`.

Tests: `tests/order_refunded_event_test.php`; `tests/order_refund_attempts_test.php` adds the events up after every outcome.
