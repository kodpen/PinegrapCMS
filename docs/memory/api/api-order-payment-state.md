---
name: api-order-payment-state
description: payment.paid_at, awaiting_payment and provider on the API's Order (every Order answer): what each says, how a client finds the paid orders, the site without the column
module: ecommerce
---

## What do they say?
- `payment.paid_at`: `orders.paid_at` as an ISO moment, null when 0 (not paid yet, or an order paid before the column was kept, 2026.4.4).
- `payment.awaiting_payment`: `pg_order_awaiting_payment()` on the row, the rule View Order's "Awaiting bank transfer" / "Payment pending" and the printed order use: an Offline Payment, a card to be charged (`commerce/card-to-be-charged.md`), or a PayPal Checkout or Stripe-processing card order, with `paid_at` 0, status complete or exported.
- `payment.provider`: the driver that took the payment (`stripe`, `iyzico`, …), '' when it is not known (`commerce/payment-provider-of-order.md`).
- The first two are null on a site whose `orders` lacks `paid_at` (`api_order_state_columns()` reads it only when present).

## Why were they added?
- The `mcp-job-order-shipped` hunt (PR #12557): asked for "yesterday's paid orders", a client could not tell a bank transfer still to come from a card already charged; `paid_at` 0 alone is no answer, since older paid orders keep 0.
- The paid orders of a day: `GET /orders?updated_since=<day>&date_to=<day>&status=complete,exported`, then the ones with `awaiting_payment` false.

## Where is it declared?
- `api_order_present()` / `api_order_schema()` in `includes/api/resources/orders.php`; the `orders.list` description and details in `includes/api/schema.php`. Test: `tests/api_order_present_test.php`.

Related: docs/memory/commerce/payment-stripe-method-named.md, docs/memory/commerce/print-order-header-facts.md
