---
name: api-storefront-confirm
description: POST /storefront/checkout/confirm: places an order paid offline, by a card at Stripe or with nothing due; what it asks and in which order, what refuses it, two calls at once
module: order_placing
---

## Which orders does it place? (`includes/api/resources/storefront_confirm.php`)
- Offline payment, a card in Stripe's own fields ([[api-storefront-card-fields]]), or nothing due. Any other payment service is 409 `payment_method_unavailable`.
- PayPal's and iyzico's own page is written, but not offered: the confirm answers 202 and the order is placed when the shopper is back ([[api-storefront-payment-page]]).
- Architect (2026-12-27): the order has no checkout page. Its Pre-Save and Post-Save Hook Code does not run (the API text and the scope's description say so), its custom fields are not asked, the receipt is the plain one, and an account is opened only where a line grants a folder.

## What does it ask, in which order?
- Prices being moved to another base currency, an address the shop has blocked, the shipping chosen (`pg_cart_checkout_shipping_check()`), the gift cards, the checkout as `GET /storefront/checkout` answers it (nothing missing, no message of type `error` or `warning`), the caller's `total`, the method, the documents, then the website's checks: `pg_order_lines_check()`, `pg_order_uses_check()`, `pg_order_stock_hold_check()` ([[submit-order-checks-split]]).
- The gift cards and store credit are held until the call ends (`pg_order_gift_card_use_lock()`), before their balance is read; another order holding them is 409 `order_refused`.
- Any other total, a lower one too, is 409 `total_changed` with the new totals. A page left open keeps the price it showed ([[price-changed-while-checkout-open]]); a call reads the cart again each time.
- A refusal leaves the order open, with what had to change changed and priced again; the same call with the new total goes through.
- "The shop's currency has changed" and "prices include tax now" are not told: both notes live in a visit, and a call has none, so they would come every time. The total says it.

## What does it write? (`includes/fn/order_placing.php`)
- `pg_order_placing_contact()`: the contact by the checkout's own functions ([[submit-order-checks-split]]). A customer's card is filled only where it names nobody.
- `orders.opt_in` is 1 by default: it is written as answered; when nobody was asked, 1 for a customer who is subscribed already, else 0 (`pg_order_opt_in_unasked_write()`).
- Where the shop asks no billing address (`api-storefront-checkout.md`), an order with one recipient takes the recipient's.
- `pg_order_placing_complete()`: the figures shown, no page, no payment id, then `pg_order_complete_from_payment()` with driver `''`. The figures alone are `pg_order_placing_figures()`, which an order paid at a service writes before it asks the service.
- `Pinegrap-Shopper-Address` is kept with the accepted documents and as the order's address.

## What if two calls come at once?
- The second waits at the cart's lock and is 410 `cart_closed` with the order number, or 409 `idempotency_in_progress` with the same key. 25 rounds of three calls at once left one order and one receipt each (confirmed 1, 2026-12-27).

## What if the first confirm's charge got no answer?
- The confirm alone asks the payment service anew (`api_storefront_cart_hold()` with `$places`) and completes an order whose payment was taken: 410 `cart_closed` with the order number. Nothing taken: it goes on and charges once. Still unknown: 409 `cart_being_paid`.
- Not in a rehearsal, and not with a gift card among the lines, which no call of an application makes.

## Held against the website?
- Nine kinds of order placed both ways left the same rows of order, lines, recipients, contact, groups and events, but for the account the page opens (confirmed 1, 2026-12-27).

## Tests?
- `tests/api_storefront_confirm_test.php` (helper `storefront_confirm_run.php`).

Related: docs/memory/api/api-storefront-checkout.md, docs/memory/api/api-storefront-idempotency-key.md
