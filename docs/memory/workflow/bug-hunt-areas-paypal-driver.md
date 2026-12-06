---
name: bug-hunt-areas-paypal-driver
description: Bug hunt of the PayPal Checkout driver (2026-12-05): two faults fixed (refund answer read as unclear, ORDER_ALREADY_CAPTURED), one issue (#13660), what read clean
---

## Which area and files?
- `includes/payments/paypal.php`: token, authorize (order create), complete (read, capture, the capture's answer, the fee), refund, cancel, notify (webhook check, events), amounts in minor units and the order's currency.
- Earlier hunts left out: `bug-hunt-areas-payment-gateways-callbacks.md`, `bug-hunt-areas-payment-order-currency.md`.

## What was fixed?
- A refund answered with a 5xx, a body that is not JSON or a 2xx without a refund status was a plain refusal: a return's refund went back to received and could be made again on PayPal's screen while the first one had gone through. Now unclear (`commerce/payment-driver-paypal.md`, `commerce/payment-unclear-answers.md`).
- A capture answered 422 `ORDER_ALREADY_CAPTURED` (two returns at once) told a paying visitor "The payment was not accepted." and ended the wait. The order is read again now; a COMPLETED order gives its capture's answer.

## What became an issue?
- #13660: the incomplete order keeps the PayPal order id, the capture webhook reports the capture id, so `pg_payment_notify_outcome()` reads a capture message for an order left incomplete as another shop's and drops it in silence. The fix is in `includes/payments/callback.php`, outside this hunt's file.

## What read clean?
- Amount text per currency (HUF, JPY, TWD whole units), the order's currency in every operation, the belongs check on the read order (id, custom_id, amount), a total changed at PayPal (not captured) or after capture (refunded in full), PENDING capture placed unpaid, DECLINED/FAILED captures.
- Refund request ids with `refunded_amount`; a whole-unit rest refunded without an amount; cancel by the rest of the capture.
- The webhook's byte-for-byte verify body, its 4xx/5xx split, ignored events, `custom_id` as the order reference, the amount in the capture's currency.

## What was left?
- PayPal's refund and reversal events (`PAYMENT.CAPTURE.REFUNDED`, `REVERSED`) are not subscribed and not read, so a refund or chargeback made on PayPal raises no alert, unlike Stripe. The webhook's event list is a design choice (`commerce/payment-driver-paypal-webhook.md`), not a fault.
- A cancel answered 5xx stays "MANUAL REFUND REQUIRED" for every driver: the cancel path does not honour unclear (`pg_payment_cancel_outcome()`).

## What was not run?
- No PayPal sandbox, no browser; the answers are the fixtures' shapes.

Related: docs/memory/workflow/bug-hunt.md, docs/memory/commerce/payment-driver-paypal.md
