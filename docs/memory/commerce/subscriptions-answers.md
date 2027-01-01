---
name: subscriptions-answers
description: The product form answers a subscription's next order carries, as the shop sees them: the subscription's page, GET /subscriptions/{id}, and the notice after a corrected order
module: subscription_answers
---

## Where does the shop read what a subscription holds now?
- "Form answers" on its page (`view_subscriptions.php?id=`), a piece at a time where each has a form of its own; `answers` in `GET /subscriptions/{id}`, in the shape of an order line's.
- Both are `pg_subscription_answers_rows()`: the subscription's own `line_answers`, else the first order's line with its files and the answers about a bundle's products, which is what a renewal copies (`subscriptions-own-line.md`).
- Before (#23095) a customer who changed only a number plate left "The form answers were changed." and no panel screen said the new plate until the next order.
- The list, the customer's subscriptions, the moves and the assistant keep the `Subscription` object; only the single read is `SubscriptionDetail`. Without `orders:read` its `answers` is null, as the buyer's name is.

## Why does the history not hold the earlier and the new text?
- An event's `detail` is written once and read by the page, the export and a data copy. A text of the customer in it would have to be emptied by the erasure and replaced in the copy, line by line, and old lines cannot be told apart. `line_answers` is emptied and replaced already, so the page reads it live and the event stays without a text.
- The answers shown are today's: after an erasure they are gone from the page and from the API too.

## What does "Edit the answers" on a subscription's order say?
- The corrected order alone changes. When the next order will not read the corrected line, View Order says that the next orders of subscription #n keep the earlier answers and leads to the subscription's page, where staff change them (`edit_subscription.php`) (#23096). `POST /orders/{id}/answers` gives the same words in `subscription_notice` and the number in `subscription_id`, also in a dry run.
- `pg_subscription_answers_left()` is the rule. Said for a renewal's order, and for the first order once the subscription has answers of its own. Not said when the next order reads the corrected line, when the subscription already holds the new answer or does not ask that question (by field, else by name), when it is cancelled or ended, or its last payment is taken.
- The correction is not carried over by itself: which of the two texts is right for the next orders is the shop's to say.

## How does that rule find the subscription?
- The line's own first, by `order_id` and `order_item_id` together (PR #24171): both are written once, by the insert of `pg_subscription_create_from_order_line()`, and only `order_id` has an index. By the line alone every subscription of the shop was read: 22 ms on MariaDB 10.11 and 120 ms on MySQL 8.0 with 30,000 of them, now under 1 ms.
- Only when there is none, the one whose renewal the order is: its id from `subscription_events.order_id`, then the row by that id. That column has no index (#24152), so every event is read: 12 ms with 120,000, for a renewal and for an order without a subscription.
- The two are not joined by OR, and the events are read without DISTINCT: MariaDB then reads them by `idx_subscription`, 67 ms in place of 10.

Tests: `tests/subscription_answers_test.php`, over the SQLite shop of `tests/helpers/subscription_answers_run.php`.

Related: docs/memory/commerce/order-line-answers-edit.md, docs/memory/commerce/subscriptions-change.md, docs/memory/api/api-line-answers-write.md
