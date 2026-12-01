---
name: bug-hunt-areas-orders-cart-screens
description: Bug hunt of the order and cart screens (visitor cart and checkout, panel order list and view): five faults fixed in #12685, what was read clean and left
---

## What was the area?
- The visitor's cart and checkout: `shopping_cart.php`, `cart_action.php`, `remove_item_from_cart.php`, `update_order.php`, the designer cart and express order widgets (`includes/fn/widgets_cart.php`); the panel's order list (`view_orders.php`, `includes/fn/order_list.php`) and order view (`view_order.php`, `includes/fn/order_view.php`).

## What did it fix? (#12685 lists each with file and line)
- The designer cart and express order ran only `check_inventory()`: a product's minimum and maximum quantity and an event's places were left to the submit, so the cart totalled 50 of a product limited to 5. Both now run `check_quantity()`, `check_inventory()`, `check_reservations()` in the legacy order (`tests/cart_widget_quantity_checks_test.php`).
- The classic cart (`shopping_cart.php`) kept the File Upload files of the units a lowered quantity removed; it now calls `pg_pfu_quantity_lowered()` as `cart_action.php` does.
- The order exports doubled the quotation marks of custom billing and shipping answers twice (`12" pizza` as `12"" pizza`) and warned on an order without an exported field; the answers go through `csv_cell()` once and read as empty when missing.
- The designer cart printed a negative total when the session's discount exceeded the cart; the token prints the total held at zero.
- The designer cart's Applied Offers named every order discount whose rule was met; only `orders.discount_offer_id` (the best, `pg_offer_best_order_discount()`) is listed now.

## What was read clean?
- `cart_action.php`: quantity, donation, product form, gift card, recurring and offline-payment saves; the coupon, pending offer, quick add, save for later; the `send_to` and checkout redirect.
- `remove_item_from_cart.php`, `update_order.php` and `pg_order_update_request_error()`, the list's quick filters against the pills (`pg_order_list_quick_sql()`, `pg_order_view_states()`), the previous period, the row states and the money of the list and the view.

## What did the sandbox show? (owner 2026-12-01: a hunt also looks at its screens)
- View Order (`tools/screenshots/shoot.js --only=view_order`), All Orders, the cart and the express order (`/cart`, `/express-order` of the `turkish_default` starter with a line in the cart), 1440 and 390 px, light and dark for the panel: no PHP warning, no script error, no broken drawing.
- The list names an incomplete order by its billing name in the Order Number column: stated in the code, not a fault.

## What was left?
- An incomplete order with an address shows "Not shipped" in the list's Shipping column, while its payment pill is hidden; hiding it also changes the quick filters' SQL (`pg_order_list_quick_sql()`), so it was not done in a hunt.
- The designer cart's recurring total counts only rows charged later, so a subscription starting today shows no recurring total while the payment periods table lists it; the code comment calls it intended, so it was not changed.

Related: docs/memory/workflow/bug-hunt.md, docs/memory/commerce/cart-save-for-later.md, docs/memory/commerce/product-form-upload-field.md
