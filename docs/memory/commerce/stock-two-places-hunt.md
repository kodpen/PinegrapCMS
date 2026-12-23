---
name: stock-two-places-hunt
description: Bug hunt of goods moved between two warehouses while the shop sells (2026-12-23): transfer, pickup, counter sale, count and cancel followed on a sandbox
module: stock_locations, stock_sales, stock_moves
---

## What does the hunt follow?
- One product at a warehouse (the default location) and a store: a transfer that arrives short and one that comes back, a sale on the site, a pickup, a counter sale, a count and a cancelled order, each piece followed by place and in total.

Related: docs/memory/commerce/stock-locations-decisions.md, docs/memory/commerce/stock-moves-hunt.md
