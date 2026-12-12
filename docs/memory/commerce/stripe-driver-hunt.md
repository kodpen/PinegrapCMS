---
name: stripe-driver-hunt
description: Bug hunt of the Stripe PaymentIntents driver (2026-12-12): UGX/ISK amounts, Checkout locale of the card update page, classic charge refunds by webhook; what read clean and what was left
module: payments
---

## What was fixed?
- UGX charged a hundredth of the price: it sat in the zero-decimal list, but Stripe takes UGX (and ISK) as two decimals ending in 00. Now `pg_payment_stripe_amount()` rounds them to a whole unit ×100; `pg_payment_stripe_whole_units()` covers the refund's fraction check (`payment-driver-stripe.md`).
- The card update page (Checkout setup mode) failed for a site language off Checkout's locale list (`ar`, `uk`, …) or with a lower-case region (`pt-br`): `pg_payment_stripe_checkout_locale()` (`subscriptions-stripe.md`).
- `charge.refunded` / `charge.dispute.created` of a classic charge (`ch_`, no PaymentIntent) were ignored; now found by the charge id.

## What read clean?
- Signature check (any `v1`, 300 s after the HMAC), the four events, idempotency keys (intent, BLIK, refund, renewal, Customer, setup), the 3-D Secure and BLIK return with the amount check and void, refund/cancel, `card_type` naming, renewal and confirmation, subscription cancel, the Payment Element options matching the intent.

## What was left?
- A JPY (zero-decimal) order whose total holds a fraction of a yen is charged the rounded yen; the webhook's amount (whole yen ×100) then differs from `orders.total`, so a completion from `payment_intent.succeeded` alerts instead of completing. The comparison is the callback's (`payment-callback.md`), not the driver's.
- Stripe.js gets the site locale lower-cased (`pt-br`); Stripe.js falls back without refusing anything.
- No Stripe call: tests with a stand-in only.

Related: commerce/payment-driver-stripe.md, commerce/subscriptions-stripe.md, commerce/payment-stripe-local-methods.md
