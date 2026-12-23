---
name: payment-driver-paypal
description: PayPal Checkout on Orders v2 (method 'PayPal Checkout', 11.0.50): redirect, capture in complete(), a PENDING capture placed awaiting payment, refund and cancel by capture id
---

## What is it?
- `includes/payments/paypal.php`, key `paypal`, redirect driver for the payment method `PayPal Checkout` (appended to the `orders.payment_method` ENUM by 11.0.50). `PayPal Express Checkout` stays the classic NVP code in submit_order.php.
- `connect_apps` `payment_paypal`: `client_id`, `client_secret` (sealed), `mode` (`live`/`sandbox`), `webhook_id`; switch, Mode on the card, keys on Connections. Return mode `paypal_return`.
- No SDK: a client-credentials token per operation, then `api-m(.sandbox).paypal.com` over `pg_curl_run()`, `Prefer: return=representation`. Each operation has a `*_with($…, $settings, $http)` twin for tests.

## How does a payment go?
- `authorize()`: POST `/v2/checkout/orders`, intent CAPTURE, one purchase unit (`custom_id` = order id, amount only), return_url = cancel_url = the checkout return address, PAY_NOW, NO_SHIPPING. Redirect to the `payer-action` (or `approve`) link; state `paypal_order`, `order_id`, `amount`.
- `complete()`: GET the order (the return's query is not read); id, `custom_id`, amount and currency must match the state. APPROVED → capture (`PayPal-Request-Id: pg-capture-<id>`, so a reload repeats nothing); a total changed since approval → not captured, nothing taken. COMPLETED (lost first answer) → read its capture. CREATED / PAYER_ACTION_REQUIRED / VOIDED → "cancelled". Capture COMPLETED → paid, PENDING → pending; DECLINED, FAILED, 422 INSTRUMENT_DECLINED → refused. A capture for another amount is refunded in full.
- `transaction_id` = the capture id. Transaction Type Authorize is not followed: always CAPTURE.
- The wait (session state) goes on when the return was not this checkout's, PayPal was not reached, or the capture answer may hide a capture (5xx, not JSON, no capture in a 2xx; `pg_payment_paypal_capture_unclear()`); only PayPal's own refusal ends it.
- 422 `ORDER_ALREADY_CAPTURED` (two returns at once): the order is read again; COMPLETED gives its capture's answer, else the wait goes on. A retry from the checkout page first asks about the earlier order (`payment-lost-answers.md`).
- A PENDING capture (PENDING_REVIEW, eCheck) places the order unpaid: `pg_order_checkout_paid_at()` writes `paid_at = 0`, read as awaiting payment by `pg_order_awaiting_payment()` / `pg_order_payment_pending()`: list badge, banner "Payment pending on PayPal", Payment Received records it (`erp/erp-awaiting-transfer-orders.md`); the auto invoice waits. The capture webhooks: `payment-driver-paypal-webhook.md`.
- Only methods in `pg_order_pending_payment_methods()`: another method's older paid orders may have `paid_at = 0`. A Stripe card intent still `processing` (`pi_` id) pends too: `payment-stripe-later-result.md`.

## Refund and cancel?
- `refund()`: POST `/v2/payments/captures/<capture>/refund` with the amount; request id from order, capture, amount and `refunded_amount` (a double click: one refund). COMPLETED → refunded, PENDING → pending; unreached, a 5xx, not JSON or a 2xx without a status → unclear (`payment-unclear-answers.md`); PayPal's refusal or FAILED → a refusal. `cancel()`: the same call with `{}` (what is left of the capture). Log name `PayPal`.

## Limits?
- PayPal takes no Turkish lira: `pg_payment_paypal_currencies()`; another store currency is refused at authorize. The method still shows while switched on.
- HUF, JPY, TWD go in whole units; a fraction is refused.
- Money moves only in the return: an approval never followed by a return expires uncaptured.

## How was it verified?
- `tests/payment_paypal_test.php` (fixtures shaped from PayPal's docs), `tests/order_payment_pending_test.php`. No sandbox, no browser.

Related: docs/memory/commerce/payment-drivers.md, docs/memory/commerce/payment-method-lists.md, docs/memory/commerce/payment-refunds.md, docs/memory/commerce/payment-driver-layer-decisions.md
