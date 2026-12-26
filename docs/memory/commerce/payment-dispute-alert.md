---
name: payment-dispute-alert
description: A chargeback Stripe reports (charge.dispute.created): what the bell says, why another alert of the day does not hold it back, what View Order says when the refund of such a payment is refused
module: payments
---

## What does the shop hear of a dispute?
- The bell, the e-mail and the Site Log: the amount, the payment's number, the bank's reason, the order number, and to answer on Stripe's own screen in time and not to refund meanwhile. The order itself is not changed.
- The line stays under the alert's length (240), its last sentence is the one that may be cut.
- Only Stripe reports one. PayPal's reversal events are not read (`paypal-driver-hunt.md`); PayTR and iyzico send none.
- The outcome (won or lost) is not read either: staff record it.

## How often is it told?
- Once per dispute: the subject is the order and the dispute's number (`pg_payment_notify_alert_subject()`, `raw.dispute`). Before, a refund told the same day held it back, and only the Site Log had it.

## How is the order named?
- By its order number (`pg_order_log_number()`) in every line of `payment_callback.php`, the row id only while it is incomplete. Before, the row id stood there, which can be another order's number.

## What does a cancel of such an order say?
- The service refuses the refund. The notice after the cancel gives its words (`refund_refusal` of `process_order_cancellation()`); before, only the Site Log had them and the screen said to refund at the provider.
- The "Refund Pending" banner adds that a payment the bank took back is not refunded as well, only marked as processed. Not for a bank transfer.

Tests: `tests/payment_stripe_webhook_test.php`, `tests/payment_refunds_test.php`.

Related: docs/memory/commerce/payment-callback.md, docs/memory/commerce/card-payment-disputed-hunt.md
