---
name: subscriptions-start-day-midnight
description: A subscription starting tomorrow, ordered just before midnight, completed after it: judged by the day its total was made (legal_acceptance "at"); order_date, created_at follow (#22536)
module: order_completion, subscriptions
---

## Which day decides whether a recurring line was in the order's payment?
- The day the order's total was made, not the day the order completes. A line that starts between the two was not paid by the order: the renewal job takes its first payment, due since its start date.
- `pg_order_charged_at()` (pure) gives the moment: the total's own when such a line exists, else the completion, so every other order is dated as before.

## Where is that day kept?
- `at` of `orders.legal_acceptance`, a JSON the checkout writes on every store in the UPDATE that also writes the payment's reference (`pg_order_payment_started_query()`). It is the server's time; nothing of the request reaches it. No column was added. Architect (2026-12-28): a value in a place that keeps free values, no new column.
- It counts only for the payment it was written with: that payment's message, or a driver's return whose reference is the order's own (`pg_order_payment_total_at()`). A new payment writes its own.
- An order without it (sent to pay before the update) is judged by the day it completes.

## What is written with it?
- `orders.order_date`: the receipt, the order screens, the ERP invoice and the reports all ask "was this line charged with the order" by it. `paid_at` and `last_modified_timestamp` keep the completion's time.
- `subscriptions.created_at`, taken from the placed order's date (`pg_subscription_order_at()`), also when the return makes the rows after the message. The number of payments left and the series read it: a right `next_charge_at` alone would still count the order as the first of N payments.

## What was seen before?
- Not a free month, as #22481 supposed. After midnight the line counted in the total: the return refunded a mixed payment or said "only your card was saved", and the message alone refused the order with the money taken ("the order's items changed").
- The free month was possible only when one request ran across midnight.

## Tested?
- `tests/order_total_day_test.php` (full discount, mixed cart, rows made later, time zones, clock-change days). On a sandbox the message, sent twice, and the return, with a stand-in for Stripe. iyzico and real services were not run.

Related: docs/memory/commerce/subscriptions-later-start.md, docs/memory/commerce/subscriptions-completion-paths.md, docs/memory/commerce/order-completion-hunt.md
