---
name: order-part-refund-mail
description: A refund from View Order tells the buyer by e-mail (#19492): the box "Tell the buyer by e-mail" and the shop's sentence in the refund dialog, what the mail names, when none is sent
module: order_refund_mail
---

## Does the buyer hear of a part refund made on View Order?
- Yes, when "Tell the buyer by e-mail" in the refund dialog is on, and it is on at first. Before, the money went back and only a refund of the full amount told the buyer, through the cancellation it causes.
- Architect (2026-12-24): a box ticked at first with room for one sentence from the shop, because the staff know why the money goes back and the buyer does not; not a mail after every refund with no choice.

## What does the mail say?
- `pg_order_refund_mail_send()` (`includes/fn/order_refund_mail.php`, loaded by `view_order.php` alone): the amount, the lines when the refund was chosen by line (ERP on), the shop's sentence, and the payment method the money goes back to. Never a card's brand or number, never a number of days.
- The method is `pg_payment_method_label()`, or the method the service names (iDEAL, `pg_order_paid_with_method()`).
- In the order's language (`pg_order_mail_lang()`) and currency (`pg_order_money()`). Shipping and surcharge lines are named by their key, so they are worded in the mail's language, not the panel's.

## When is no refund mail sent?
- The refund cancelled the order: the cancellation's own mail goes, never two for one refund (`pg_order_refund_mail_due()`). The shop's sentence joins the cancellation's reason, which that mail prints and the order keeps.
- With the cancellation e-mail switched off for the site (`ECOMMERCE_CANCEL_EMAIL_NOTIFICATION`), or when the order could not be cancelled, the refund's own mail goes.
- No address on the order, a marketplace order, no sending address on the site: the box is not offered and one line says why (`pg_order_refund_mail_refusal()`).

## What if the mail does not go?
- It is sent last, after the money, its record, the lock and the cancellation: a failure changes nothing. The screen says the refund was made, the mail did not go, and not to refund again.

## What does a refused refund keep?
- The box and the sentence, always. A refusal of the amount, the quantities or a sentence too long (`PG_ORDER_REFUND_MESSAGE_MAX`) opens the dialog again with everything typed and the reason inside it; the length is looked at before any money moves.
- A refusal of another kind (another refund made meanwhile, the payment service's answer) leaves the dialog closed and the amount fresh, so an unclear answer is not sent again by a reflex.

## Can an application do the same?
- The Site API has no route that refunds a part of an order: it cancels an order, or refunds a return, and both write their own mail. A route added for it takes the same two fields.

## Tests
- `tests/order_refund_mail_test.php`.

Related: docs/memory/commerce/order-mails-language.md, docs/memory/commerce/order-status-moves.md, docs/memory/commerce/payment-refunds.md
