---
name: api-refund-through-service
description: POST /orders/{id}/refund with method service: money of an order that stays, given back through its payment service as View Order does; repeats, no clear answer, the sign-in gate
module: order_refund
---

## Can an application refund a part of an order that is not cancelled?
- Yes: `POST /orders/{id}/refund` with `method` `service`, what View Order's "Refund" > "Confirm Refund" does, and nothing it refuses. Before (#19716) only a cancelled order's refund could be recorded.
- One code for both, `includes/fn/order_refund.php`: `pg_order_refund_plan()` checks, `pg_order_refund_send()` sends and books under the payment refund lock, `pg_order_refund_follow()` does the rest (automatic receipt taken back, log, cancellation of a full refund, audit, e-mail). A later change goes there, never into `view_order.php` or the route.
- A cancelled order has no service refund, as on the screen (409 `order_cancelled`).

## Is it an amount or lines?
- With the ERP on and an owner with ERP rights (`pg_order_refund_by_lines()`) lines, as the screen asks: without them 422, whose `errors` name each open `line_id`. `amount` is then only compared (409 `amount_mismatch`).
- On an invoiced order the ids are the invoice's lines, and `return_invoice_id` names the invoice a return is due on: `POST /erp/invoices/{id}/return` takes the same lines.
- Else `amount`, in hundredths. More than total less refunded_amount: 409 with the screen's sentence.
- What the lines gave goes back with them (`commerce/order-refund-by-lines-gives-back.md`): 409 `gift_card_spent` names a used gift card, 409 `gift_card_busy` one an order is using now.

## And the booking whose deposit the order is?
- `cancel_booking` true cancels it with a refund of all that is left, behind the gate `orders.update` asks (`bookings:write`, 403). Left out it stays and its staff member is told (`commerce/booking-deposit-given-back.md`).

## What keeps a repeated call from refunding twice?
- `refunded_was`, required: the order's `refunded_amount` as read, the screen's hidden field. The second call gets 409 `refund_changed`. Over MCP there is no Idempotency-Key, so this is the guard there.
- Two calls at the same moment: one gets 409 `refund_busy`.

## What when the payment service gives no clear answer?
- As the screen: nothing is booked, the service's words are given. The route answers 200 with `changed` false and `service_refund.unclear` true: an error would give the Idempotency-Key back and the same call would send the money again.
- The Site Log line (`pg_order_refund_unclear_line()`) is the trace, written for the screen's refund too. For an hour (`PG_ORDER_REFUND_UNCLEAR_WAIT`) any API refund of the order is refused with 409 `refund_unclear`, until `confirm_unclear` true says a person looked, or staff recorded it on View Order (`commerce/order-refund-record-only.md`). Architect (2026-12-24).
- The screen shows the warning, is not held back and offers to record the refund.
- Limit: the line is found by its text, so a software language changed within the hour hides it.

## Who is refused?
- An app connected by sign-in over MCP: `api_order_refund_money_gate()` comes before the order is read (`api-moves-money-path.md`).

## What does the customer hear?
- The refund's own e-mail unless `notify` is false; `message` is the shop's sentence. A refund of all that is left cancels the order and that mail goes. `customer_notice`: email, cancellation_email, marketplace, failed (the refund stands), none.

Tests: `tests/order_refund_service_test.php`. Related: docs/memory/api/api-order-payment-and-refund.md, docs/memory/commerce/payment-refunds.md, docs/memory/commerce/order-part-refund-mail.md
