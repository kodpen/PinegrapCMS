---
name: payment-callback
description: payment_callback.php?driver=<key> (PR #2143): what reaches notify(), how the order is found, what each answer does (alerts; records a pending payment), status codes, firewall entry
---

## What is it?
- Root endpoint for a payment service's servers; logic in `includes/payments/callback.php`. No session; the driver's signature check is the only credential. POST only (405), a valid key whose driver defines `notify` (404), body up to 1 MB (413).
- The answer is JSON `{status}`; a driver's `reply` (PayTR's `OK`) goes out as `text/plain` instead on a 200 (`pg_payment_callback_reply()`, #3036).
- Address: `pg_payment_callback_url($key)`, shown read-only as "Webhook Address" on a `notify()` driver's settings.

## How is the order found?
- `order_reference` all digits → `orders.id`; otherwise it is the payment id kept as `orders.transaction_id` (`pg_payment_notify_order_terms()`). An order whose own transaction id differs from the message's is treated as unknown (another shop on the same service account).

## What does each answer do?
- `pg_payment_notify_outcome()` (pure) → http, status, log, alert:
  - not signed, unreadable, no secret: 400 `refused`; driver threw: 500 `error` (retried); `raw.ignored`: 200 `ignored`; no matching order: 200 `unknown_order` (a second payment alerts: `payment-no-payment-unheard.md`).
  - `paid` for an order placed with its payment pending (`pg_order_payment_pending()`: PayPal, Stripe `processing`) at `orders.total`: 200 `recorded`, `mark_paid`, the receiver runs `pg_order_mark_paid()`; another amount alerts (`payment-driver-paypal-webhook.md`).
  - `paid`/`authorized` for a `cancelled` order with `paid_at` 0: `alerted`, "refund … or restore the order" (was silent, #7199). `paid_at` set: the cancellation handled it, `nothing`.
  - Otherwise `paid`/`authorized` for an order not `incomplete`: 200 `nothing`. For an `incomplete` one whose own payment it is, for its total, in the order's currency (`pg_payment_notify_matches_order()`): `complete`, the receiver completes it (`order-completion-from-payment.md`).
  - The receiver then answers `completed` (log line with the order number), `nothing` (another request first) or `alerted` (refused). Any mismatch: the line + "… not for its own payment, its total or the store's currency. The order was not completed …".
  - `refunded` for more than `orders.refunded_amount` (else `nothing`, `payment-callback-known-refund.md`), `cancelled` (not for an `incomplete` order: a declined try, `nothing`), `pending` (Stripe's dispute): the line + "The order was not changed."
- An `alerted` line goes to `log_activity(…, 'SYSTEM')` and `pg_ops_alert('payment_notice', …)` (once per order a day, a second payment once per payment a day; log line every time).

## Why complete here? (A3, #3021)
- Decided (#2382): `order-completion-from-payment.md`.
- The match: the order keeps the payment id in `transaction_id` (#2199), the answer's `amount` (integer hundredths) equals `orders.total`, or exceeds it with `installments` ≥ 2 (PayTR, `pg_payment_paid_totals()`, #3070), its `raw['currency']` (#3021) is the order's currency (`pg_order_amount_currency()`). iyzico's 3-D Secure page names no payment: only alerts.

## What does the order keep for a later completion? (A3a, #2998; #3021)
- Before the redirect, `pg_order_payment_started_query()` (pure) writes on the incomplete order: payment id, `total`, `payment_method`, `subtotal`, `discount`, `tax`, `shipping`, `gift_card_discount`, `surcharge` (minor units, `round()`) and, behind `pg_schema_has()`, `checkout_page_id` (11.0.120) and `legal_acceptance` (11.0.121, `pg_order_legal_acceptance_json()` or NULL).

## Firewall?
- In `waf_is_api_request()` and `waf_country_api_scripts()` (any country). No offence on a bad signature: a wrong stored secret would ban the service.

## How was it verified?
- `tests/payment_stripe_webhook_test.php`, `payment_paypal_webhook_test.php`, `payment_callback_*_test.php`; no real delivery.

Related: commerce/payment-drivers.md, commerce/payment-driver-stripe.md, platform/ops-alerts.md
