---
name: customer-cancel-refund-sentence
description: When the customer's cancel form, the cancellation e-mail and the staff notice speak of a refund by hand: payment money by what the cancel decides, card money by its own sentence
module: ecommerce, order_cancel_parts, widgets_parts_forms
---

## When does the cancel form speak of a refund by hand?
- Only where the customer's cancel would leave payment money for staff to give back (`manual`). Before, it stood for every order with a total and a payment method other than Offline Payment: also where the payment goes back by itself or none arrived, and never for a bank transfer that did arrive.
- Shown: auto refund off, or no driver that can cancel; a partly refunded payment; a bank transfer that arrived; an answer that rests on something gone (`unread`); payment money that already pays another invoice.
- Not shown: a payment the service voids; a transfer or a pending payment that never arrived; a card nobody charged; an order refunded in full; a free order.
- Gift card and store credit money alone does not show it: the sentence is about the payment. That money has its own sentence, below.

## When does the form speak of gift card and store credit money?
- "What was paid by gift card or store credit is returned separately, by hand. Please contact us about it.": whenever the order still owes card money, beside the payment's sentence or alone. `pg_order_cancel_cards_text()` (`includes/fn/order_cancel_parts.php`) decides it for the page and for the e-mail.
- No condition name of its own: `pg_sw_order_cancel_cards_say()` puts it after the design's own refund warning (the element shown by `cancel_needs_refund`), in that element's look, before the conditions are applied. A saved page needs no change; a design that deleted the warning shows neither sentence.
- The older `__cancel_form` prints both itself.

## When does the e-mail after it speak of a refund by hand?
- Where the cancel's payment step ended in `manual_required`, whatever gift cards paid: `process_order_cancellation()` hands that to the e-mail and returns it as `payment_by_hand` for the staff notices (`cancel_order.php`, `view_order.php`, the bulk cancel). `refund_status` alone cannot tell, as card money sets it too.
- A payment that never arrived is told of no refund; one whose void the service refused is, pending or not.

## Who decides?
- `pg_order_cancel_settle($order, $unread, $attempt_refund, $money_elsewhere)` (`includes/fn/ecommerce.php`): `pg_order_cancel_payment_plan()` with the site's switch, then `unread`, then the money on other invoices. `process_order_cancellation()` acts on it.
- `pg_order_cancel_leaves_refund($order_id, $unread)` asks the same of the same columns (`pg_order_cancel_row()`) for the page; it writes nothing and calls no payment service. A new rule of the cancel's refund goes into `pg_order_cancel_settle()`, never beside it.
- The order view asks it once, only while the order may be cancelled, and gives the answer to the designer's condition `cancel_needs_refund` and to the older `__cancel_form`. A page already designed needs no change.

## What can the page not know?
- A void the payment service refuses becomes a refund by hand after the page was read; the cancellation e-mail then says so.

## What can the Refund Pending banner not know?
- The order screen's banner reads the cancelled order's row, not the cancel's answer: of a pending payment whose void was refused, beside card money, it names the card money alone. The notice after the cancel, the site log and the e-mail say both.

Tests: `tests/customer_order_cancel_test.php`, `tests/order_cancel_payment_by_hand_test.php`, `tests/widget_default_parts_order_forms_test.php`

Related: docs/memory/commerce/customer-cancel-nothing-given.md, docs/memory/commerce/order-cancel-refunded-payment.md, docs/memory/designer/widget-default-parts-order-forms.md
