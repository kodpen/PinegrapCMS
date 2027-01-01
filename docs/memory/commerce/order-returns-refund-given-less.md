---
name: order-returns-refund-given-less
description: A return's refund where the payment service gave back less than it was asked for: the sum it names is booked, told and kept on the return, and how the rest is refunded (#24063)
module: returns
---

## What does a return's refund book when the service gives back less?
- The sum the service names in its answer's `amount`, by `pg_order_refund_given()`, as View Order does (`order-refund-attempts.md`). No sum named, the same or more: the asked one. A difference below the smallest unit of the order's currency is none.
- `pg_return_refund()` lowers the amount before it books, so everything follows it: `orders.refunded_amount`, the `order_refunds` row, the attempt, `order_returns.refund_amount`, the money that pays another invoice, the commissions of an order refunded in full, the audit line, the event and the buyer's e-mail.
- Goods, points, folder access, tickets and stock go by the returned units, not by the sum: they are taken back whole, as where staff type a smaller amount.
- Before (#24063) the asked sum was booked everywhere and the rest could not be refunded any more.

## What is said?
- `short` of the answer (`pg_order_refund_short_text()`): a warning on View Return, or on Return an Invoice where the refund goes on there, a Site Log line, and a sentence on an assistant's card. The API's `refund.amount` is the sum given.

## How is the rest refunded?
- With another refund of the return, ERP on or off: [[order-returns-refund-the-rest]]. The sentence names the return's screen while that door is open, else the order (only shipping fell short).
- With the ERP off also from View Order, or with `POST /orders/{id}/refund`, as an amount. With the ERP on a refund there goes by lines, and the returned lines are not open any more.
- What gift cards paid is never asked of the service; it can go back by hand or as store credit, the second time too.

## What about the other ways a return's refund is booked?
- "Send It Again" of a refund that came back: `order_returns.refund_amount` goes down by what was given less, and the press says so.
- An attempt settled later books what the attempt asked for. Asking the service finds a refund only with that sum (`pg_payment_refund_found()`); another sum stays unclear for a person.
- By hand, store credit, an exchange: no service is asked.

Tests: `tests/returns_without_goods_test.php`, `tests/order_refund_attempts_test.php`. Related: docs/memory/commerce/order-returns-refund.md, docs/memory/commerce/refund-came-back.md
