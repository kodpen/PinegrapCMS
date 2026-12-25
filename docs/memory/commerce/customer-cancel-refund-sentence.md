---
name: customer-cancel-refund-sentence
description: When the customer's cancel form says "Payment refunds are processed manually" (cancel_needs_refund): only where the cancel leaves payment money to staff, by the function the cancel itself asks
module: ecommerce
---

## When does the cancel form speak of a refund by hand?
- Only where the customer's cancel would leave payment money for staff to give back (`manual`). Before, it stood for every order with a total and a payment method other than Offline Payment: also where the payment goes back by itself or none arrived, and never for a bank transfer that did arrive.
- Shown: auto refund off, or no driver that can cancel; a partly refunded payment; a bank transfer that arrived; an answer that rests on something gone (`unread`); payment money that already pays another invoice.
- Not shown: a payment the service voids; a transfer or a pending payment that never arrived; a card nobody charged; an order refunded in full; a free order.
- Gift card and store credit money alone does not show it: the sentence is about the payment, as in the cancellation e-mail (docs/memory/commerce/order-cancel-card-parts.md).

## Who decides?
- `pg_order_cancel_settle($order, $unread, $attempt_refund, $money_elsewhere)` (`includes/fn/ecommerce.php`): `pg_order_cancel_payment_plan()` with the site's switch, then `unread`, then the money on other invoices. `process_order_cancellation()` acts on it.
- `pg_order_cancel_leaves_refund($order_id, $unread)` asks the same of the same columns (`pg_order_cancel_row()`) for the page; it writes nothing and calls no payment service. A new rule of the cancel's refund goes into `pg_order_cancel_settle()`, never beside it.
- The order view asks it once, only while the order may be cancelled, and gives the answer to the designer's condition `cancel_needs_refund` and to the older `__cancel_form`. A page already designed needs no change.

## What can the page not know?
- A void the payment service refuses becomes a refund by hand after the page was read; the cancellation e-mail then says so.

Tests: `tests/customer_order_cancel_test.php`

Related: docs/memory/commerce/customer-cancel-nothing-given.md, docs/memory/commerce/order-cancel-refunded-payment.md, docs/memory/designer/widget-default-parts-order-forms.md
