---
name: bug-hunt-areas-erp-api-order-profit
description: The bug hunt of an order's profit and the profitability report through the external API (2026-12-10, PR #14813): the three faults fixed, what was read clean and what was left
---

## Which area was hunted?
- `includes/erp/api_order_profit.php`: `GET /erp/orders/{id}/profit` and `GET /erp/profitability`, and so the MCP tools `erp_orders_profit` and `erp_profitability`, against what the Profit card (`order_profit_view.php`) and Accounting › Profitability (`erp_profitability.php`) read.

## What did the hunt's PR fix? (PR #14813)
- A cancelled or open order answered with the profit worked out before it was cancelled, until the job's recheck removed the row; the card shows nothing for it. `erp_api_order_profit_counted()` answers it as not computed.
- With `product_id`, `orders` still counted every order of the period. It is now the product's groups added up (an order has one channel and a group counts it once).
- `channels[].orders` added up the product groups, so an order of two products counted twice. The route counts each channel's orders with `erp_api_profitability_channel_orders_sql()` over the rows the report reads (period, finished orders, the 20,000-row cap).

## What was read clean?
- Money: `api_money()` on minor units the job stored; margin from `erp_order_profit_margin()`, null without revenue; break-even from the same `erp_profitability_break_evens(date('Y-m-d'), $target)` call as the screen.
- Channel filter: `erp_profitability_channel_in()`, anything else 422 on `channel`; `uncomputed` 0 with a channel, as on the screen.
- Gate: `erp:read` with the owner ceiling, ERP routes only while `ERP_ENABLED`; 503 `service_unavailable` before the tables of 11.0.250.
- The period comes from `erp_api_report_period()` (held by PR #14807 then, not read here).

## What was left?
- No database here: the channel count's SQL is pinned by `tests/erp_order_profit_api_test.php`, not run.
- The API gives null both for no sales in 90 days and for "Out of reach"; the route's text says so, so it is no fault.

Related: docs/memory/workflow/bug-hunt.md, docs/memory/api/api-erp-order-profit-routes.md
