---
name: cart-quick-add-nameless-product
description: Cart and Express Order: Payment Schedule box on a phone, quick add names of a product with only a SKU, payment period of a recurring product saved without one
---

## How does the quick add list name a product without a Product Name?
- By its Product ID / SKU alone, `ONLYSKU ($25.00)`: `get_shopping_cart.php` and `get_express_order.php`, in the system and the custom layout, and the cart widget (`_pg_render_quick_add()`) join the two boxes with `pg_product_pair_name()` (`includes/fn/widgets_catalog.php`). A name alone reads `Blue mug ($25.00)`; without either box the price stands alone.
- Symptom (#19281): the list read `ONLYSKU -  ($25.00)`; the dash was added whenever there was a SKU.

## Which payment period does a recurring product without one get on these two pages?
- One the customer cannot change is counted under Monthly; one whose schedule the customer sets, with nothing chosen yet, is counted under "Unknown". Both have a row in the pages' own list of periods, which starts with "Unknown" (#18943).
- The order preview, the receipts and My Account's order page keep no such row and add a period with `pg_order_view_period_add()` (`includes/fn/order_view.php`).
- Tried on a sandbox in both layouts of both pages: no PHP warning. Once the buyer picks a period and updates, the charge stands under it.

## Why was a subscription's Payment Schedule unreadable on a phone?
- In the system layout a line's payment schedule, gift card and product form stand in a row whose first cell is empty. On a narrow page that cell must have the class `mobile_hide`, or it takes half the width.
- Symptom: at 390 px the Frequency box was 47 px wide, its choice not visible, and the lines above it were pressed into the left half. Now 165 px (242 px on a phone's own browser).
- Test: `tests/cart_layout_warnings_test.php`; the names: `tests/product_store_name_test.php`.

Related: docs/memory/commerce/cart-express-order-warnings.md, docs/memory/commerce/product-name-label.md
