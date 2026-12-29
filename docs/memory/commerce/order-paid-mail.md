---
name: order-paid-mail
description: The e-mail that tells a buyer their awaited payment was received (Payment Received, an ERP receipt, a service that pays later): when it goes and when not, its amount and link
module: order_paid_mail
---

## When is the buyer told that their payment arrived?
- Owner (2026-12-24, agent channel poll 423): "Sistem e-postası gitsin". One system mail when the payment an order waited for is recorded, whichever door records it: Payment Received on the order screen, an ERP receipt that closes the order's invoice, a payment service that settles later.
- The call that recorded the payment asks for it (`pg_order_paid_mail()`): `pg_order_mark_paid()`, and `pg_order_gift_card_short_paid()` for the part gift cards left unpaid. A second click or a second door records nothing and sends nothing.
- Architect (2026-12-24): a payment taken back and recorded again sends the mail again, since nothing stores that it went.

## When is it not sent?
- `pg_order_paid_mail_amount()` (pure) answers 0: an order paid at checkout never comes here; nothing to pay, a cart, a cancelled order, a marketplace order (the marketplace tells its buyer), a gift card part still unpaid, a payment no longer recorded.
- A receipt for a part of the money: only the one that makes the order paid sends it. Nor when a payment is taken back, or there is no address to write to. A counter sale: `order-mails-contact-address.md`.

## What does it say?
- The order's language (`pg_order_mail_lang()`): "The payment of your order #1004 has been received", and the amount in the order's currency: `orders.total`, or the gift card part when that is what was recorded last. Goods credited on a return invoice while the payment was awaited are taken off (`pg_order_paid_mail_credited()`, #22668): the mail said the whole total although the buyer paid the rest. All of it credited: no mail.
- "View your order" opens the site's order page in the mail's language (#23431), only for an order whose buyer has an account that still exists: it asks `pg_order_mail_button_drawn()`, the receipt mail's rule.
- A membership the payment opened: the product's title, the member number and a link to the membership entrance (`pg_order_paid_mail_memberships()`), as the receipt says them; the receipt was mailed while the membership still waited, so it could not name them. An account's number is written only when the mail goes to that account's own address (`pg_order_paid_mail_member_note()`).

## Why does it wait inside an ERP receipt?
- `erp_invoice_refresh_paid()` marks the order paid inside the receipt's transaction, which may still be rolled back. The mail is built at the end of the request from the order as it is stored then: a receipt that was undone sends nothing.
- An error while it is built goes to the error log; the recorded payment stays.

## How was it checked?
- `tests/order_paid_mail_test.php`, and each case above on a sandbox through the order screen, an ERP receipt in two parts and one rolled back.

Related: docs/memory/commerce/order-mails-language.md, docs/memory/commerce/gift-card-short-awaiting-payment.md, docs/memory/erp/erp-order-part-payment.md, docs/memory/erp/erp-order-waits-again.md
