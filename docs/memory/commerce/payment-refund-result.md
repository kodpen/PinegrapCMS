---
name: payment-refund-result
description: A refund's own name at the payment service (refund_key) and refund_result(), which asks a service what became of a refund whose answer was lost: what each driver sends and reads, what stays unclear
module: payment_refund_result
---

## How does a service know one refund from another?
- `$order['refund_key']` (40 characters, 0-9 and a-f, `pg_payment_refund_key()`) is the refund's own name; without it the drivers send what they sent before.

| Service | Sent as | Read back from |
|---|---|---|
| Stripe | Idempotency-Key and `metadata.refund_key` | `GET /v1/refunds` of the payment |
| PayPal | PayPal-Request-Id and `custom_id` | the capture names its PayPal order, whose `payments.refunds` list them |
| PayTR | `reference_no` (`PG<order id>R<key>`); no idempotency key | the status inquiry's `returns` |
| iyzico | conversation id; no idempotency key | the payment report's `cancels` and each line's `refunds` |

## What does refund_result() answer?
- `pg_payment_<key>_refund_result($order, $sent)`, `$sent` = key, amount, at. It only asks and never sends money: refunded, pending, failed (made, and the money came back) or none (the service lists no such refund). Any failure means that nobody knows.
- `pg_payment_refund_found()` decides for all of them. Unclear: a refund of the same amount without a name made since (somebody may have made it by hand), ours with another amount or an unexplained state, a list that is not whole.

## Which limits are known?
- Stripe keeps an idempotency key for at least 24 hours; the list of refunds has no such end.
- PayTR gives a refund no state. iyzico documents no value of `refundStatus` but 1, so another one is unclear.
- iyzico's SDK joins a second value to the report's address with another `?`: only the payment id is sent.
- Written from the services' documentation (2026-12-25) and PayPal's published API description; no real service was asked.

Tests: `tests/payment_refund_result_test.php`. Related: docs/memory/commerce/order-refund-attempts.md, docs/memory/commerce/payment-unclear-answers.md, docs/memory/commerce/payment-refunds.md
