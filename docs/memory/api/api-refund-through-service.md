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
- With the ERP off `lines` are optional and `amount` may be lower than they come to (`commerce/order-refund-lines-without-erp.md`).
- Else `amount`, in hundredths. More than total less refunded_amount: 409 with the screen's sentence.
- What the lines gave goes back with them (`commerce/order-refund-by-lines-gives-back.md`): 409 `gift_card_spent` names a used gift card, 409 `gift_card_busy` one an order is using now.

## And the booking whose deposit the order is?
- `put_stock_back` (with `lines`; left out: yes): `commerce/order-refund-stock.md`.
- `cancel_booking` true cancels it with a refund of all that is left, behind the gate `orders.update` asks (`bookings:write`, 403). Left out it stays and its staff member is told (`commerce/booking-deposit-given-back.md`).

## What keeps a repeated call from refunding twice?
- `refunded_was`, required: the order's `refunded_amount` as read, the screen's hidden field. The second call gets 409 `refund_changed`. Over MCP there is no Idempotency-Key, so this is the guard there.
- Two calls at the same moment: one gets 409 `refund_busy`.

## What when the payment service gives no clear answer?
- As the screen: nothing is booked, the refund attempt stays open (`commerce/order-refund-attempts.md`). The route answers 200 with `changed` false, `service_refund.unclear` true and `service_refund.attempt_id`: an error would give the Idempotency-Key back and the same call would send the money again.
- Every later refund of the order gets 409 `refund_unclear` with the attempt's id in `error.id` until it is settled: by the scheduled run or on View Order. No parameter goes past it, and there is no API call that settles it. A return's refund and the restore of an order answer the same.

## Who is refused?
- An app connected by sign-in over MCP: `api_order_refund_money_gate()` comes before the order is read (`api-moves-money-path.md`).

## What does the customer hear?
- The refund's own e-mail unless `notify` is false; `message` is the shop's sentence. A refund of all that is left cancels the order and that mail goes; with `lines` not always, `cancels_order` of a dry run says it (`commerce/order-refund-cancels.md`). `customer_notice`: email, cancellation_email, marketplace, failed (the refund stands), none.

Tests: `tests/order_refund_service_test.php`. Related: docs/memory/api/api-order-payment-and-refund.md, docs/memory/commerce/payment-refunds.md, docs/memory/commerce/order-part-refund-mail.md
