---
name: subscription-events-order-index
description: subscription_events.idx_order (11.0.470): which subscription an order renews is found by the order, no longer by reading every event; the questions that use it and what was measured
module: subscriptions
---

## Why does subscription_events have an index on order_id?
- A renewal order is marked only by `subscription_events.order_id` (`subscriptions.md`), so "which subscription does this order renew" starts from the order. Without the index each such question read the whole table, 13 ms with 133,000 events.

Related: docs/memory/commerce/subscriptions.md, docs/memory/release/open-version-creates-last-shape.md
