---
name: refund-came-back
description: A refund the payment service accepted and that failed there later (refund.failed, PAYMENT.REFUND.FAILED): what is taken back, "Send It Again", and what the reports show in between
module: order_refund_attempts
---

## How does the store learn of it?
- Stripe `refund.failed`, PayPal `PAYMENT.REFUND.FAILED`. The shop must tick the new event at the service; an endpoint set up before does not send it.
- Any driver may tell it: `notify()` answers status `failed` with `refund_reference` and `raw.refund` (key, reference, message). `pg_payment_answer()` needs no `order_reference` then: PayPal's message names only the refund.
- `pg_payment_callback_refund_failed()` calls `pg_refund_attempt_came_back($driver, $refund)`, one function for every service: by the refund's key, else its reference. A refund the store did not send through an attempt changes nothing.

## What happens to the books?
- The attempt becomes refused and keeps its sum. `orders.refunded_amount` goes down; the `order_refunds` row stays with `amount_cents` 0, its day and its lines. A cancelled order's refund is `manual_required` again. Site Log, a `payment_notice` alert and `order.refunded` below 0 (`api/order-refunded-event.md`).
- Goods, tickets, points and a return invoice already written stay as the refund left them: the customer is still owed the money. The alert names the invoice.
- An automatic payout of the ERP till is not taken back: staff correct it.

## What do the return and the buyer read?
- View Return says the money came back to the store and did not reach the customer (`pg_refund_attempt_return_came_back()`). The buyer's order reads the return as before its refund ("goods received"), as it does while the service has not confirmed one (`pg_return_refund_unconfirmed()`); both read "Money refunded" before (#23113).
- After "Send It Again" the return's reference is the refund that reached the customer.
- The badge on View Return and the Returns list still says "Money refunded".

## What does "Send It Again" do?
- A new attempt of the same sum. When it is paid the same row gets its sum back (`pg_refund_attempt_book_again()`), so nothing is given back twice and the day does not move.
- When it gives the last money back, the order is cancelled, as after every refund of all that is left (#24053, [[order-refund-cancels]]). A return's refund cancels nothing.
- Not offered once the refund was given another way, or once the ERP card paid back so much that less is left (#24144), or for a cancellation's void, which has no row (it has one where cards paid a part: `order-cancel-void-beside-cards.md`).

## What do the readers of order_refunds show in between?
- Sums per order (referral report and commission, ERP till and settlement): without this refund; right again after the resend. No report sums the table by day.
- The buyer's order timeline and Google Analytics leave a row of 0 out. A refund already sent to Analytics stays there; Xero and QuickBooks take theirs back and make it again after the resend (`api/accounting-sync-changes.md`).
- Readers of the noted lines (units to send, order list, points, proofs, booked places) still count the lines as given back.

Tests: `tests/order_refund_attempts_test.php`, `tests/payment_stripe_webhook_test.php`, `tests/payment_paypal_webhook_test.php`. Related: docs/memory/commerce/order-refund-attempts.md, docs/memory/commerce/payment-callback-known-refund.md
