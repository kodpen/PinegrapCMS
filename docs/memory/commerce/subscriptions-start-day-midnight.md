---
name: subscriptions-start-day-midnight
description: A subscription starting tomorrow, ordered just before midnight and completed after it: the moment the order's total was made (legal_acceptance "at"), order_date and created_at written with it (#22481)
module: order_completion, subscriptions
---

## Which day decides whether a recurring line was in the order's payment?
- The day the order's total was made, not the day the order completes. A line that starts between the two was not paid by the order: its first payment is taken on its start date by the renewal job.

## Where is that day kept?
- `at` of `orders.legal_acceptance`, a JSON the checkout writes on every store in the UPDATE that also writes the payment's reference (`pg_order_payment_started_query()`). It is the server's time; nothing of the request reaches it. No column was added.
- It counts only for the payment it was written with: the message of that payment, or the visitor's return whose reference is the order's own. A new payment writes its own.
- An order without it (sent to pay before the update) is judged by the day it completes, as before.

Related: docs/memory/commerce/subscriptions-later-start.md, docs/memory/commerce/subscriptions-completion-paths.md, docs/memory/commerce/order-completion-hunt.md
