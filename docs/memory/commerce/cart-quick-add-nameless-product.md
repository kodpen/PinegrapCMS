---
name: cart-quick-add-nameless-product
description: How the quick add list of the classic cart and Express Order names a product that has only its Product ID / SKU, and which payment period both pages give a recurring product saved without one
---

## How does the quick add list name a product without a Product Name?
- By its Product ID / SKU alone, `ONLYSKU ($25.00)`: `get_shopping_cart.php` and `get_express_order.php`, in the system and the custom layout, join the two boxes with `pg_product_pair_name()` (`includes/fn/widgets_catalog.php`).
- Symptom (#19281): the list read `ONLYSKU -  ($25.00)`; the dash was added whenever there was a SKU.

## Which payment period does a recurring product without one get on these two pages?
- One the customer cannot change is counted under Monthly; one whose schedule the customer sets, with nothing chosen yet, is counted under "Unknown". Both have a row in the pages' own list of periods, which starts with "Unknown" (#18943).
- The order preview, the receipts and My Account's order page keep no such row and add a period with `pg_order_view_period_add()` (`includes/fn/order_view.php`).

Related: docs/memory/commerce/cart-express-order-warnings.md, docs/memory/commerce/product-name-label.md
