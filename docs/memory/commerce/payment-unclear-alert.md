---
name: payment-unclear-alert
description: The checkout's operations alert for a payment the service never answered: which answers raise it, its line, once per order a day, and how it meets the payment callback's alert (#18238)
module: payments
---

## When does the checkout raise an alert?
- `submit_order.php` raises `payment_notice` when a driver's `authorize` or `complete` answer is `unclear`: the money may have been taken and the order stays incomplete. A plain refusal raises none.
- Before, only the Site Log had the line, and an answer without a log line (an exception inside the driver) left nothing at all (#18238).

## What does the alert say?
- `pg_payment_unclear_line()`: the driver's last log line, as lines about an earlier payment come before it. A driver without one gets a sentence that names the service and the order, and that sentence goes to the Site Log too.
- An exception's own message is never put in it: it can carry what was sent.

## How often is it told?
- Once per order in 24 hours: the subject of `pg_ops_alert()` is `order_<id>`, `pg_payment_alert_subject()` (`platform/ops-alerts.md`), so another order's payment is told the same day and a repeated request is not. A second unanswered try on the same order writes only its Site Log line.
- None when a `payment_notice` row of the last day already names the order (`pg_payment_notice_names_order()`): the service's own message can be read before the checkout's wait ends. It names a placed order by its order number, so the rule is not used where another order has this row id as its number.
- None when that message completed the order with the payment the visitor went away with, or the one this try opened (`pg_payment_unclear_settled()`): the shopper gets the receipt (`payment-stripe-held-message.md`).
- Known limit: a message that waits for the order's lock completes the order just after the unclear answer. The alert is sent, and the shopper reads "may have been taken" above an empty cart; the card was charged once.

## What does the callback's alert do after it?
- `payment_callback.php` passes the same subject (`pg_payment_alert_subject()`), so for one order whichever comes first is told, and another order's alert is not held back. Before, any `payment_notice` alert held every callback alert for 24 hours.
- A subscription renewal's alert names no order and has no subject: any `payment_notice` row of the last 24 hours still holds it.

## Which payments are not covered?
- None known: the gateways without a driver raise it for a charge that had no answer, and again when a later try meets it (`payment-unanswered-mark.md`). The booking deposit and the form payment step raise it too (`pg_form_payment_answered()`).

Tests: `tests/payment_unclear_alert_test.php`.
Related: docs/memory/commerce/payment-unclear-answers.md, docs/memory/commerce/payment-callback.md
