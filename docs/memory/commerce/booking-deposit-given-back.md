---
name: booking-deposit-given-back
description: A booking whose deposit order was refunded or cancelled (#19474): Deposit refunded, Deposit partly refunded, Deposit order cancelled, and the box that cancels the booking with its order
module: booking_deposits
---

## What does a booking say once its deposit's order was refunded or cancelled?
- Architect (2026-12-24, #19474): the label tells the truth wherever the deposit is named, read from the order's own records of refunds, with no new column. Before, the booking read "Deposit paid" for staff and customer after its order was cancelled and refunded, because only `bookings.paid_at` was asked.
- "Deposit refunded" after a whole refund, "Deposit partly refunded" with the amount paid and the amount given back after a part of it, "Deposit order cancelled" when the order was cancelled and money is still owed.

## Can staff cancel the booking together with the order?
- Yes: the question before the cancel names the booking and carries a box, on by default for a booking still to come. A booking already past is only named.
- A cancel nobody asks a question for never cancels the booking by itself.

Related: docs/memory/commerce/booking-deposits.md, docs/memory/commerce/booking-deposit-order-names-day.md, docs/memory/commerce/order-cancellation-flow.md
