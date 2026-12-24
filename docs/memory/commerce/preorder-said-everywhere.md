---
name: preorder-said-everywhere
description: Where a sold-out product and a running pre-order are said besides the shop widgets: the starters' product card, the page's Product block, the dashboard's To ship, Edit Product's head
module: preorder, seo, product_insights, order_list
---

## What does the page's Product block say of a pre-order?
- `PreOrder` with `availabilityStarts`, the day the shopping feed gives (`pg_preorder_active_date()`), so the page and the feed agree (#19373). Before it said `BackOrder`, or `InStock` for an untracked product.
