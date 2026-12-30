---
name: api-storefront-payment-services
description: Paying at a service over the storefront API: none is offered, Stripe is built but closed; when a service may be turned on, what the drivers give, what a round in test mode has to show
---

## When may a service be paid over the API?
- None is offered today. Owner (2026-12-29): 2026.11.0 offers a card by Stripe only if its round passes; PayPal, iyzico and PayTR stay closed in it.
- Architect (2026-12-27): a service lands not offered: the list of payment ways leaves it out and confirm refuses it, both held by a test. The switch stands in the code, never in a setting: `api_storefront_payment_services()` (`includes/api/storefront_pay.php`) names the services an application may start. The list, the confirm and the API's document follow it; `array('stripe')` there offers the card.
- Each is turned on by a small PR of its own. No version goes out with a service offered before one round on the trial site in its test mode; the PR may land first and is taken back if the round is not clean (`workflow/decisions-made-product-472.md`). A person pays in that round; no agent types a card number, a test card either.
- If PayTR limits the host its page opens on, PayTR stays not offered and the architect is told.

## What holds for both?
- `*_with(…, $settings, $http)` of each driver takes a stand-in for the service, so everything below can be tested without an account.
- Start: `authorize()`, then `pg_order_payment_started_query()` keeps the payment's id (`orders.transaction_id`), the total and the figures. End: `pg_order_complete_from_payment()`, by the service's message or by the shopper's return, whichever is first. A repeated confirm asks about the earlier payment first.
- The shopper's return address: [[api-storefront-return-hosts]].

## Stripe: how is it done?
- The calls, the return and the switch: [[api-storefront-card-fields]].
- `prepare()` gives an application's page what it needs: publishable key, amount in Stripe's units, currency, method types, capture method, locale. The page builds its fields with exactly these, else Stripe refuses. BLIK is left out by itself: it needs the site's own waiting page (`page_step`).
- A missing webhook secret closes no card, as on the website: a buyer who never comes back then leaves the order open.
- `authorize()` takes the page's ConfirmationToken (`ctoken_…`) and a `return_url`, and answers paid, authorized (held), pending, redirect with the bank's address, refused or unclear.
- `complete()` reads `payment_intent`, `order_id` and `amount` from the visit's state. An API order has no visit; the same three stand in its row (`transaction_id`, `id`, `total`), so `pg_api_payment_return()` builds the state from the row.

## PayTR: what is there, what is missing?
- `authorize()` takes the two return addresses in `$settings` (`ok_url`, `fail_url`); today `pg_payment_paytr_return_urls()` makes them from a checkout page, which an API order has not.
- It answers `html`, a page of the site's own that frames `https://www.paytr.com/odeme/guvenli/<token>`. The token or the address is not answered apart, and an application needs it.
- `user_ip` is the shopper's address. In an API call the connection is the application's server, so it has to be the address the call names (`Pinegrap-Shopper-Address`).
- There is no `complete()`: only PayTR's message completes the order; the return says nothing. `look()` asks PayTR about a payment.

## What does a round have to show?
- Stripe, with test keys and a webhook secret: a token made on the application's page on another host is accepted; a 3-D Secure round comes back to the application's address; the signed message completes the order once, also when the shopper never returns.
- PayTR, with the shop's own number, key and salt and the notification address entered at PayTR: the page is given; it opens in a frame on another host; the message completes the order.

Related: api/api-storefront-confirm.md, commerce/payment-driver-stripe.md, commerce/payment-driver-paytr.md, commerce/order-completion-from-payment.md
