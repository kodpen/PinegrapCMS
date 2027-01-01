---
name: order-cancel-void-beside-cards
description: A cancel that voids the card payment of an order gift cards or store credit paid too: the payment is booked as refunded and the order goes on owing the cards' part (pg_order_void_beside_cards())
module: order_cancel_settled
---

## What does a voided order owe that cards paid a part of?
- The cards' part. The void's amount goes into `refunded_amount` with an `order_refunds` row `refund`, and `refund_status` is `manual_required`: as after a refund of the whole payment (PR #24064). An unclear void settled as paid does the same.
- View Order shows Refund Pending with that part, "Mark refund as processed" gives it as store credit, and My Account reads "Refund in progress". The order can be restored, as its money came back only in part (`order-restore.md`).
- Symptom fixed: the void left `refunded`, which stands for everything the order owed. View Order was green, the dialog and the API refused the store credit, the buyer read "Refunded", and only the e-mail and the Site Log knew of the cards' money.
- An order no card paid keeps what the void wrote: `refunded` and no amount.

## What stays as the payment step reported it?
- The cancel's answer, the buyer's e-mail and `order.cancelled`: `refund_status` `refunded`, the payment is back.

## What does the cancel box offer?
- Store credit for the cards' part alone where the payment is voided (`pg_order_cancel_credit_owed()`).

## And a void the service gives up later?
- Its attempt names the row, so it is taken back and can be sent again as any refund (`refund-came-back.md`).

Tests: `tests/order_refund_attempts_test.php`. Related: docs/memory/commerce/order-cancel-gift-cards.md, docs/memory/commerce/order-cancel-card-parts.md
