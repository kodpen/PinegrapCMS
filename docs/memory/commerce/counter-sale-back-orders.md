---
name: counter-sale-back-orders
description: A product that takes back orders (products.backorder = 1) is sold at the counter past its stock, as the site's cart sells it; the till refused it as out of stock before PR #12615
---

## Does the till sell a product past its stock?
- Only one that takes back orders: `local_sale_stock_error()` answers '' for `backorder = 1`, the rule of the site's cart (`pg_cart_add_stock_refusal()`, `check_inventory()`).
- Every reader gives it the column: the scan (`local_sale_find_product()`), a pick from the search (`local_sale_add_item()`), a line's quantity (`local_sale_set_qty()`), the cart lines (`local_sale_lines()`) and `POST /orders`.
- The cart row's + button is not held at the stock for such a product; the search list does not grey it out at 0.
- Completion takes the stock as the site's checkout does (`pg_order_complete_line_stock()`).

## What went wrong before?
- The till said "This product is out of stock." (or "Only N in stock") and refused a product the site's cart sold on back order; completing a sale refused it too.

Test: `tests/local_sale_qty_input_test.php`. Related: docs/memory/commerce/counter-sale-cart-session.md
