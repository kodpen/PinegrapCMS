---
name: preorder-limit
description: "How many may be pre-ordered" on Edit Product (products.preorder_limit): what counts as sold on pre-order, who asks how many are left, and what a buyer reads when the pre-order is full
module: preorder
---

## How many pieces of a product may be pre-ordered?
- As many as "How many may be pre-ordered" says, beside the pre-order date on Edit Product (`products.preorder_limit`); empty is no limit. Owner (2026-12-24): the limit is added (agent channel poll 439, `workflow/decisions-made-schema-97.md`).
- It binds only while the product's pre-order runs (`pg_preorder_active()`): once stock is in, the stock decides.
- What is sold is counted from the order lines that keep their pre-order date (`order_items.preorder_date`); no counter is stored.
- One helper in `includes/fn/preorder.php` answers how many are left, and every place that sells asks it.

Related: docs/memory/commerce/product-preorder.md, docs/memory/commerce/stock-holds-record.md
