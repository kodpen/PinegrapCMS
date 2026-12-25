---
name: preorder-limit
description: "How many may be pre-ordered" (products.preorder_limit): what counts as sold on pre-order (an unpaid order too), how the last piece goes to one buyer, who asks how many are left, what a full one says
module: preorder
---

## How many pieces of a product may be pre-ordered?
- As many as "How many may be pre-ordered" says, beside the pre-order date on Edit Product (`products.preorder_limit`); empty is no limit. Owner (2026-12-24): the limit is added (agent channel poll 439, `workflow/decisions-made-schema-97.md`).
- It binds only while the pre-order runs (`pg_preorder_active()`): once stock is in, the stock decides. Ending the pre-order clears it. Before the upgrade nothing is limited (`pg_preorder_limit_ready()`).
- A variant has its own limit: saving a group gives each variant the same number, counted apart.

## What counts as sold? (architect, 2026-12-24)
- Placed order lines that keep a pre-order date (`order_items.preorder_date`), and the units inside bundles sold that way; no counter is stored (`pg_preorder_sold()`). Edit Product shows the count.
- A cancelled order and a returned unit give their place back.
- A line whose own day has passed AND that was sent (or whose access opened) belongs to an earlier pre-order: a date moved later keeps the unsent lines counted, and a second pre-order after everything was sent starts empty.
- Left as it is: a second pre-order started before the first one's day still counts the sent lines; a line sent after its old day, while the date was moved, stops counting.

## Does an order that is not paid yet keep its place?
- Yes, also after its day: a line whose access or gift card waits for the payment (`access-opens-when-paid.md`) was not handed over. `order_items.access_from` holds a mark there, not a day, so "access opened" is asked with `pg_order_paid_access_waits_sql()`, never with `IS NOT NULL` alone.
- Symptom: a shop that moved the day of a full pre-order on, on or after the day, saw "Pre-ordered so far" without the unpaid orders, and sold their pieces again.

## Who asks how many are left?
- `pg_preorder_left_now($product_id, $order_id)`: limit less sold less what other checkouts are paying for; null is no limit.
- Add to cart, order form and product page: `pg_preorder_add_refusal()`. Cart and checkout: `pg_preorder_cart_check()` in `check_inventory()` cuts or removes the line with a notice. Counter sale: `local_sale_stock_error()`. API and MCP orders: `pg_preorder_line_errors()`. A bundle draws on its own limit and on its products'.
- A unit box larger than what is left: "Only N can still be pre-ordered; please lower the quantity."
- When full: the note "The pre-order is full" in place of the date, and the product feeds say `out_of_stock`. The old catalog RSS still says in stock, as for every back order.

## Two buyers at the last piece?
- `pg_stock_hold_place()` counts again under the product's lock right before the payment and claims the pieces in `stock_holds`, location 0 (`pg_stock_hold_claims()`): the second buyer goes back to the checkout, uncharged.
- A payment that returns after its claim ran out completes: a paid order is never cut, so the count can pass the limit by it (`stock-holds-placing.md`).
- The counter sale reads the claims and places none, as with stock.

## What does the API take?
- `preorder_limit` on GET and POST /products (null, or 1 and up); without a running pre-order 422. PATCH does not take it: `products_update` has no bytes left (`api/mcp-brief-params.md`). PATCH moving the date keeps the limit, ending the pre-order clears it.

Tests: `tests/preorder_limit_test.php`.

Related: docs/memory/commerce/product-preorder.md, docs/memory/commerce/stock-holds-record.md
