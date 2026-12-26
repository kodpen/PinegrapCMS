---
name: order-exchange-revenue
description: What an exchange counts in the revenue figures: the money that came in, by one expression for an order's money (PHP and SQL), and the returned lines taken off by product on the exchange's day
module: order_return_paid
---

## What is the revenue of an exchange?
- Architect (2026-12-26): the money that came in. An exchange's worth stands in two orders: the first order of 108.25 and the exchange order of 119.08, of which the return paid 108.25 (`orders.return_paid`). The shop kept 119.08, not 227.33.
- The first order's day keeps its figure; the exchange's day shows only the difference, 10.83.

Related: docs/memory/commerce/order-exchange-press.md, docs/memory/commerce/order-follows-counts.md, docs/memory/commerce/order-currency-base-sums.md
