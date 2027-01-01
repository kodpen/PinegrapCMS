---
name: preorder-limit
description: "How many may be pre-ordered" (products.preorder_limit): how the last piece goes to one buyer, who asks what is left
module: preorder
---

## How many pieces of a product may be pre-ordered?
- As many as "How many may be pre-ordered" says, beside the pre-order date on Edit Product (`products.preorder_limit`); empty is no limit. Owner (2026-12-24): the limit is added (agent channel poll 439, `workflow/decisions-made-schema-97.md`).
- It binds only while the pre-order runs (`pg_preorder_active()`): once stock is in, the stock decides. Ending the pre-order clears it. Before the upgrade nothing is limited (`pg_preorder_limit_ready()`).
- A variant has its own limit: saving a group gives each variant the same number, counted apart.

## What counts as sold?
- Every unit ordered ahead that was not given back, alone or in a set: [[preorder-limit-count]].

## Who asks how many are left?
- `pg_preorder_left_now($product_id, $order_id)`: limit less sold less what other checkouts are paying for; null is no limit.
- Add to cart, order form and product page: `pg_preorder_add_refusal()`. Cart and checkout: `pg_preorder_cart_check()` in `check_inventory()` cuts or removes the line with a notice. Counter sale, API and MCP orders: `pg_preorder_line_errors()`. A bundle draws on its own limit and on its products'.
- A unit box larger than what is left: "Only N can still be pre-ordered; please lower the quantity."
- A product another one requires is not added once full: the cart says it is not available.
- When full: the note "The pre-order is full" in place of the date, and the product feeds, the page's own feed and its Product block say out of stock (#24111).

## Two buyers at the last piece?
- `pg_stock_hold_place()` counts again under the product's lock right before the payment and claims the pieces in `stock_holds`, location 0 (`pg_stock_hold_claims()`): the second buyer goes back to the checkout, uncharged.
- A payment that returns after its claim ran out completes: a paid order is never cut, so the count can pass the limit by it (`stock-holds-placing.md`).

## What does the API take?
- `preorder_limit` on GET and POST /products (null, or 1 and up); without a running pre-order 422. PATCH does not take it: `products_update` has no bytes left (`api/mcp-brief-params.md`). PATCH moving the date keeps the limit, ending the pre-order clears it.

Tests: `tests/preorder_limit_test.php`.

Related: docs/memory/commerce/preorder-limit-count.md, docs/memory/commerce/product-preorder.md, docs/memory/commerce/stock-holds-record.md
