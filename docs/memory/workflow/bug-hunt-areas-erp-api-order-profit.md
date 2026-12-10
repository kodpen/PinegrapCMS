---
name: bug-hunt-areas-erp-api-order-profit
description: The bug hunt of an order's profit and the profitability report through the external API (2026-12-10): faults fixed, what was read clean and what was left
---

## Which area was hunted?
- `includes/erp/api_order_profit.php`: `GET /erp/orders/{id}/profit` and `GET /erp/profitability`, and so their MCP tools, against what the Profit card and Accounting › Profitability read.

Related: docs/memory/workflow/bug-hunt.md, docs/memory/api/api-erp-order-profit-routes.md
