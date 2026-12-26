---
name: order-refund-record-only
description: "The money went out: record it only" in View Order's refund box: booking a refund that got no clear answer, when it is offered, what settles it; the used gift card the refund and cancel boxes name
module: order_refund_unclear
---

## A refund got no clear answer and the money did go out: where is it recorded?
- In View Order's "Refund" box, with the button "The money went out: record it only". Staff look on the service's own screen first, choose the lines or type the amount as for any refund, and press it.
- Nothing is sent to the service. The rest is what a refund it answered does: refunded amount, the `order_refunds` row, the return invoice's hand-over, folder access, membership days, unused gift cards, event tickets, points, the e-mail, the cancellation of an order refunded whole.
- Before: an order that stays had no place for it ("Mark refund as processed" is for a cancelled order, and a return holds no gift card line), so what the lines gave stayed with the buyer.
- Architect (2026-12-25): what a refund takes back is taken once the money is known to be out, once, by the same function.

## When is it offered?
- `pg_order_refund_unclear($order)`: the newest Site Log line of an unclear refund of the order (`pg_order_refund_unclear_line()`), within 30 days (`PG_ORDER_REFUND_UNCLEAR_OFFER`), of an order that is not cancelled and has payment money left.
- A refund booked after that line settles it (sent again and paid, a return's refund, the recording itself). A recording also names the line in its row's note (`unclear:<log id>`), so a clock put back does not offer it twice.
- A refund the service refused afterwards does not settle it: "already refunded" is what a service says when the first one went out.
- Limits, as the line is found by its text: a cleared Site Log or another software language ends the offer.

## How is it booked once, and by whom?
- `pg_order_refund_record($order_id, $ask, $unclear)` takes the unclear refund as an argument (its id is enough) and goes through `pg_order_refund_send()`, so the lock, `refunded_was`, the amount left and the currency's decimals are the same checks. A refund that no longer waits: code `no_unclear_refund`, nothing written.
- The same form and handler as the refund, so whoever may refund may record. The API has no such call; its unclear answer and its 409 `refund_unclear` say where to record.
- A gift card of the lines used since the refund does not hold the recording back, as the money is gone: the unused cards stop, the used one goes on and the box names it. "Confirm Refund" stays held by it.

## What does the service's own message do?
- It stays an alert, as Stripe's message names no line. While an unclear refund waits, the alert and the log line point to the button (`pg_payment_notify_unclear_refund()`). After the recording the message is a known refund.

## What do the boxes say of a used gift card?
- The refund box of an amount and the cancel box name each used card the order sold and what was spent from it (`pg_order_refund_cards_spent_texts()`), in the base currency. Neither is held back.
- Architect (2026-12-25): staff may have to give all the money back (a dispute, a wrong charge), but not without having read it.

Tests: `tests/order_refund_record_test.php`. Related: docs/memory/commerce/payment-unclear-answers.md, docs/memory/commerce/order-refund-by-lines-gives-back.md, docs/memory/api/api-refund-through-service.md
