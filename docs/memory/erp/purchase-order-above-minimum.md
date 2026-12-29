---
name: purchase-order-above-minimum
description: New purchase order from Minimum stock offers one more than what is missing, as a count at the minimum is still Low (#22807)
---

## How much does the order offer?
- One more than what the product lacks: minimum 16, 14 on hand, the line says 3. `erp_purchase_order_suggested_quantity()` (`includes/erp/purchase_orders.php`).
- Architect (2026-12-28): "Low" is a count at or under the minimum (`pg_product_stock_low()`), so an order back up to the minimum left the product on the list. It is an offered figure; the person can change it on the line.
- At least 1 for a product picked while it is above its minimum. Without a minimum (0) a product is never low, and nothing is added.

## What counts as on hand?
- The count, below zero too, and what is still to come on other purchase orders (`erp_stock_minimum_order_quantities()`). When what is to come only reaches the minimum, the line asks for the one that lifts it over.
- An untracked product counts as 0. A set is replaced by its parts and their need (`commerce/product-set-shown-whole.md`).
- Counts and minimums are whole units; half a unit to come is rounded so that whole units are asked. Pinegrap keeps no pack size and no smallest order quantity.

## Does Stock Planning use it?
- No: it works out its own quantity from sales and lead time (`erp_stock_plan_forecast()`) and sends it with the order.

Tests: `tests/erp_purchase_order_test.php`, `tests/erp_stock_minimum_on_order_test.php`, `tests/erp_stock_plan_screen_test.php`.
