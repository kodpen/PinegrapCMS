---
name: api-storefront-beside-the-page-hunt
description: Bug hunt of the same cart ordered over the storefront API and on the website's own pages (2026-12-31, #24005): billing details, unanswered charges, amounts, mails, pre-orders; fixed, clean, left
module: order_placing, order_preview_billing, order_under_payment
---

## What was looked at?
- On a sandbox each cart was placed once with `POST /storefront/checkout/confirm` and once on the website (Express Order, or the Order Preview of a site without a billing page). Every row and e-mail the two left was compared. Stripe was a local stand-in.

## What was fixed? (PR #24005)
- A charge whose answer was lost, then a second confirm: 409 `cart_being_paid` even once Stripe said the money was taken. Without Stripe's own message the order was never placed. The confirm now asks the service and completes the order (`api-storefront-confirm.md`).
- A cart closed by a payment nobody can ask about (`commerce/payment-unanswered-mark.md`) read "being paid for right now" for days. The refusal is now the website's sentence (`pg_order_under_payment_sentence()`).
- A site whose Order Preview takes the buyer's details sells without a billing address; the API refused the same cart until it had one (`api-storefront-checkout.md`).
- A subscribed customer's order said Opt-In: No when the confirm left `opt_in` out. It says Yes, as on the website (`commerce/order-opt-in-nobody-asked.md`).
- A pre-order was sold without a word of its day: a message `preorder` of type `info` names it (`api-storefront-cart.md`).

## What read clean?
- The same to the cent, line by line: goods shipped, taxed and not; tax in the prices with a coupon; a single-use key code; an offer that adds a product; a set; a pre-order; a subscription; a membership product; a gift card for a part and for all; store credit; reward points; an automatic invoice of an order with nothing due. (confirmed 1, 2026-12-31)
- The same consents, legal documents, contact groups, folder access, stock, notices and one receipt each, bcc to the shop.
- Different on purpose, no page being there: the plain receipt, the page's own name for the offline payment, no address book entry, `payment_installment` 1 instead of 0.
- Nothing taken after a lost answer: the old payment is ended at Stripe and the next confirm charges once, or places an offline order. A price changed meanwhile: the order is placed at the amount taken. A shopper still at the bank: 409.

## What was left?
- A customer whose cart is closed by an unanswered payment can start no other cart over the API; the website opens an empty one (#24014).
- An order whose card was declined keeps the recipient's address as its billing address if the recipient is changed before the next try (only on a site that asks none).
- Not tried: a booking (never in a cart), a dated ticket (refused, `api-walks-left-untried-hunt.md`), a market's currency placed from a visit of that market, real Stripe.

Tests: `tests/api_storefront_confirm_test.php`, `api_storefront_checkout_test.php`, `api_storefront_cart_test.php`, `order_opt_in_no_billing_page_test.php`.

Related: docs/memory/api/api-storefront-confirm.md, docs/memory/api/api-storefront-checkout-hunt.md, docs/memory/api/api-storefront-payment-hunt.md
