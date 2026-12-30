---
name: api-storefront-card-fields
description: A storefront API order paid with Stripe's own card fields - payment-intent, confirm with a token, 202 and the bank, the signed return, which shop offers it
module: api_order_payment
---

## Is it offered?
- Yes: `api_storefront_payment_services()` names `stripe` (`includes/api/storefront_pay.php`, [[api-storefront-payment-services]]). With an empty array the route `payment-intent` and the confirm's `payment_token`, `return_url` and 202 leave the API and its document (`api_storefront_pay_routes()`).
- Only by a shop whose card gateway is Stripe with its keys stored (`api_storefront_card_driver()`). Any other lists no card, and answers 409 `payment_method_unavailable`.
- A subscription that starts later, with nothing due today, is the website's (`kind` `website`): the confirm refuses it. One with something due keeps the card at Stripe for its renewals; without a Stripe customer nothing is charged.

## What does an application call?
- `POST /storefront/checkout/payment-intent`: what the page builds Stripe's Payment Element with (the driver's `prepare()`), and `total`, the card's total with its surcharge. Nothing is made at Stripe.
- `POST /storefront/checkout/confirm` with that `total`, `payment_token` (the page's ConfirmationToken) and `return_url`. Both want an `Idempotency-Key` (400 `idempotency_key_required`).
- 201: paid, held or settling later, the order is placed. 202: the bank asks the buyer; send them to `next_action.url`. 402 `payment_declined`: the service's words. 409 `payment_unclear`: nobody knows yet, or it was taken and the order could not be completed; the staff are told.
- After a 202 `GET /storefront/checkout` says how it went: 410 `cart_closed` with the order's number is placed, 409 `cart_being_paid` still open, 200 not paid.

## Why can a repeated confirm not charge twice?
- The cart's payment lock is held for the whole call. The driver asks about the order's earlier payment first, and Stripe is sent a key made of order, token and amount: the same token twice is one payment.
- Everything sent with a token has to stay the same between two calls, the return address too (so it carries no time): Stripe answers a token repeated with other values with `idempotency_error`, which says nothing of the first charge and is 409 `payment_unclear`, never a refusal.
- After `payment_unclear` a new token may start another payment, as on the website. The order's row has no payment id then, so Stripe's signed message only tells the staff.
- After a 202 the row has the id: the message completes the order also when the buyer never returns.

## Where does the buyer come back to?
- To `payment_return.php` of the site, whose address carries order, application, currency and the application's address, signed (`includes/fn/api_order_payment.php`). It asks Stripe about the payment the order's row names, completes the order and sends the buyer on.
- The address decides nothing: a wrong signature does nothing, and a return naming another payment than the row's asks nothing (asking would cancel a payment under way).
- The application's host is looked up in its list again at the return ([[api-storefront-return-hosts]]).
- Without a `return_url`, or with a host no longer listed, the buyer sees the site's own page with the order's number and nothing else of the order. It opens no session: the receipt page belongs to a visit, which such a buyer has not.

## Was it run?
- On a sandbox with a stand-in for Stripe: declined, paid, the same token again, 202 with each return, the signed message without a return, a lost answer. Four returns at once, and five confirms at once with one token, left one order and one charge (confirmed 1, 2026-12-29).
- A shop with Stripe's keys not complete, and one whose card gateway is iyzico, listed offline payment only (confirmed 1, 2026-12-30). Stripe itself was never asked there.

## Tests?
- `tests/api_storefront_card_fields_test.php`.

Related: docs/memory/api/api-storefront-confirm.md, docs/memory/api/api-storefront-return-hosts.md, docs/memory/commerce/payment-driver-stripe.md
