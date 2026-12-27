---
name: api-storefront-checkout
description: The checkout over the storefront API (/storefront/checkout): what it takes beside the cart, whose checkout a call opens, what missing lists, why its amounts are named cart_totals
module: order_billing
---

## What is a checkout? (`includes/api/resources/storefront_checkout.php`)
- The cart's own order while it is `incomplete`; no row of its own. It has been started once the order has an e-mail address. One a cart: a second start changes it and answers 200, not 201.
- It is opened by what opens the cart, through `api_storefront_cart_open()`: the same refusals, the payment asked before anything is read or written (`api-storefront-cart.md`). A cart nothing can be bought from is 409 `cart_empty`.

## Which routes write a customer's or a bill's data?
- `storefront.checkout.create` and `.update`: e-mail, billing address, phone, purchase order number, note. Recipients, methods and arrival dates are written by `storefront.cart.shipping` alone (`api-storefront-cart-shipping.md`).
- The write is `pg_order_billing_write()` (`includes/fn/order_billing.php`), shared with `express_order.php`. It takes a list of columns, so no other column of the order can be named. `submit_order.php` keeps its own copy.
- A new country clears the state and the zip code that are not sent with it, and ends a tax exemption with its VAT id: it was given for the other country.
- `billing_complete` stays 0, so the website's own steps still ask.

## What does a typed e-mail address or phone start?
- Nothing: no contact, no subscription, no answer in the consent log, no abandoned cart mail. That pass of `job.php` reads the order's contact, which a guest's API cart has none of; the website's form makes one (confirmed 1, 2026-12-27). A signed-in customer's cart is reminded at the account's address, not the typed one.
- A guest who types an account's address gets none of its data; only a customer token brings the account's e-mail address.

## What does `missing` list?
- What `submit_order.php` and `express_order.php` would refuse, each by the name a call sends (`field`, `recipient_id`): `pg_order_billing_missing()`, a recipient without a method, one without an arrival date while the store offers any. `tests/order_billing_test.php` holds the list against `submit_order.php`.
- An arrival date no longer offered, or whose day is over, is asked again.
- Not asked: the custom fields and forms of an express order page, since a call has no page.
- A gift card or a product with a form, put in on the website, is a message of type `error`, code `unsupported_cart`.

## Why is it cart_totals and not totals?
- They are `pg_cart_totals()`, what the cart page shows: no gift card, surcharge, tax exemption or store credit. The name keeps a caller from charging them as the final sum. The charged amounts get a field of their own beside it, and no field is renamed.

## Does the billing or delivery country change the market?
- No, as on the website: only `pg_market_choose()` sets it (the country list, a link that names a country), and no checkout page calls it. An address decides the shipping and the tax; a cart priced in euro stays in euro at the same price when it goes to another market's country.

## What comes with the next parts?
- The documents' texts beside the charged totals, the tax number, tax office and VAT check. Then, with the confirm, the acceptance of the legal documents and the KVKK consent: the documents print the charged total, and the website keeps none on an open cart. `orders.legal_acceptance` on a cart would stand in for a later one (`pg_order_legal_acceptance_in_language()`).
- `orders.opt_in` is 1 by default and nobody was asked here: the confirm must not read it as an answer.

## Tests?
- `tests/api_storefront_checkout_test.php` (helper `storefront_checkout_run.php`), `order_billing_test.php`, `ship_to_choice_test.php`.

Related: docs/memory/api/api-storefront-cart.md, docs/memory/api/api-storefront-cart-shipping.md
