---
name: subscription-events-order-index
description: subscription_events.idx_order (11.0.470): which subscription an order renews is found by the order, no longer by reading every event; the questions that use it, figures on four servers
module: subscriptions
---

## Why does subscription_events have an index on order_id?
- A renewal order is marked only by `subscription_events.order_id` (`subscriptions.md`), so "which subscription does this order renew" starts from the order. Without the index each such question read every event of the shop, and the hourly opening of pre-orders asks it once an order (#24158).
- `idx_order (order_id)` is in the `CREATE TABLE` of step 11.0.128 and in `baseline.sql`; step 11.0.470 adds it where the table was created without it.
- Owner (2027-01-01): the index is added before the version is out (poll 14443). Reason: subscriptions first ship with 2026.11.0, so no installed site has old rows and now is the cheapest moment (`workflow/decisions-made-schema-147.md`).

## Which questions use it?
- `pg_subscription_folder_access_ended_lines()` (opening a pre-order, completing, cancelling), `pg_order_receipt_charged_no_renewal()`, `pg_subscription_answers_left()`, `pg_review_request_subscription_asked()` and `pg_order_review_due_key()`. `EXPLAIN` names `idx_order` in each on MySQL 5.7 and 8.0 and MariaDB 10.2 and 10.11.

## What was measured?
- 30,000 subscriptions, 133,000 events, medians in ms (2027-01-01), without and with the index:

| Question | MariaDB 10.11 | MySQL 8.0 |
|---|---|---|
| Is the order a renewal (receipt) | 13.9 / 0.08 | 14.4 / 0.10 |
| Lines whose access ended | 18.4 / 5.1 | 23.5 / 7.5 |
| Was a review asked | 62.7 / 0.4 | 48.7 / 0.5 |
| Order a review is asked under | 132 / 0.1 | 25.9 / 0.1 |
| Subscription an answer is changed on | 19.9 / 6.2 | 100 / 30.8 |
| One event written | 0.064 / 0.066 | 0.105 / 0.098 |

- Pre-orders opened in one pass of about ten seconds: 400 orders, with the index 1,000 (MariaDB 10.11) and 600 (MySQL 8.0). A pass ends with a batch of 200 orders, so the figure is that coarse.
- Adding the index: 0.05 to 0.10 s.

## What is still slow?
- What is left of "lines whose access ended" and "subscription an answer is changed on" is another read: `subscriptions.order_item_id` is in no index, so a condition on the line alone reads every subscription. Ask by `subscriptions.order_id` as well, which has one.

Tests: `tests/subscription_events_order_index_test.php`.

Related: docs/memory/commerce/subscriptions.md, docs/memory/commerce/preorder-file-opens-on-its-day.md, docs/memory/release/open-version-creates-last-shape.md
