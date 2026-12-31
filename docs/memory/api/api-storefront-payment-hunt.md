---
name: api-storefront-payment-hunt
description: Paying an order over the storefront API, read and walked for faults: what was fixed, what read clean, what was left
module: storefront_payment
---

## What did the hunt of the storefront API's payment look at?
- `POST /storefront/checkout/payment-intent`, `POST /storefront/checkout/confirm`, the return from a payment page (`payment_return.php`), the service's message, the job's part `storefront_payments` and `tools/storefront_trial_app.php`.
- Walked on a sandbox with a stand-in for Stripe (2026-12-31).

## What was fixed? (PR #23814)
- A recurring product bought over the API was charged once and never again: its line had no payment schedule, so no subscription was made, the receipt showed an empty one, and a product that starts later was charged today. The website writes the schedule when its cart page is shown; `api_storefront_cart_schedules()` now does it whenever the API brings a cart up to date, before the prices. A passed start date is moved there too (`commerce/recurring-calendar-days.md`).
- A confirm of a cart no longer complete (the last piece gone) left a PHP warning: such a checkout has no `totals`. The answer, 409 `checkout_incomplete`, was right.
- A payment that is not started because no return address can be signed kept the stock held for up to 15 minutes.
- The trial application said "The order is placed" of a cancelled or removed cart: 410 `cart_closed` without `order_number` is no order.

## What was clean?
- One charge and one order: the same key again, another key, three confirms at once, the return twice, the message twice, message and return at once, the message during the confirm, an answer lost on its way.
- Refused with nothing charged: another total, a price or coupon changed after `payment-intent`, a gift card spent since, a missing token or document, the last piece sold.
- Changed while the shopper is at the bank (price, coupon, stock, gift card spent elsewhere): the order completes at the amount charged, as on the website; what a gift card could not give is told to the shop by e-mail and in the Site Log.
- A decline lets the stock and the gift card go, an unclear payment keeps the stock. A message with another amount completes nothing and tells the staff.
- Store credit used and not, a gift card for a part and for all, a card held for later (`held`), a payment still `processing`, a subscription that starts later alone and beside another product.

## What was left?
- "Authorize" with a 3-D Secure shopper who does not come back: Stripe sends `payment_intent.amount_capturable_updated`, which the driver ignores. The hold stays on the card and the cart answers 409 `cart_being_paid` until the return. The driver is the website's too.
- The same `payment_token` sent with a new `Idempotency-Key` after a refusal at the bank: Stripe repeats its first answer, 202 with the address of the ended payment. A new token pays; Stripe's token is for one use.
- Not walked: PayPal, iyzico and PayTR (not offered, `api-storefront-payment-services.md`), so the job's part was read only; Stripe's real script and pages; a message in another currency.

Related: docs/memory/api/api-storefront-overview.md, docs/memory/api/api-storefront-confirm.md, docs/memory/api/api-storefront-cart.md
