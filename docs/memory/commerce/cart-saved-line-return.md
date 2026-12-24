---
name: cart-saved-line-return
description: Bringing a saved-for-later line back into the cart (joins the cart's line, stays saved while sold out), its subscription schedule, and recipients whose every line is saved (#17589)
module: ecommerce
---

## What happens when a saved line is brought back?
- `cart_action.php` (`submit_restore_saved`) asks `pg_cart_restore_unavailable()` first: a product gone, switched off, or without stock left beside the lines in the cart keeps the line saved, with "Sorry, … is not currently available.". Before, the line came back, was reported as restored, and `check_inventory()` deleted it on the page it led to.
- A product switched off (in the Recycle Bin too) leaves its saved line saved in every pricing of the cart, its price kept up to date; a deleted product's saved line goes and the notice says so once (`pg_cart_line_gone()`, #19860). Before, the pricing after the refusal took the line off with a second message.
- The stock is counted where the cart check will count (`pg_cart_restore_location()`, #18922): the cart's needs plus the saved line's (`pg_cart_restore_covers()`), at the order's own location or an open pickup place that covers them alone. A recipient whose every line is saved has nothing to ship yet, so `pg_stock_pickup_method_open()` says no for it; the restore asks the same question itself. Before, a line only Store held was refused, although the same product added from its page stayed.
- `pg_cart_restore_line()` then adds its quantity (a donation's amount) to the cart's own line of the same product, recipient and event date, as `add_order_item()` does. Before, two lines stood side by side and passed the product's maximum quantity, which `check_quantity()` checks line by line.
- A line of a product with a product form, a gift card, a subscription or an offer's gift stays a line of its own (`pg_cart_restore_joins()`): its answers belong to it.
- A second press on a line already back changes nothing.
- A recipient whose shipping is chosen is checked again with the line in it (`address-not-shipped-to-hunt.md`).

## What does Update do to a saved subscription line?
- Nothing: the schedule loop of `cart_action.php` reads the lines in the cart only. Before, the saved line's boxes, which are not on the page, read as empty: its chosen frequency and number of payments were reset, and on ClearCommerce and First Data the checkout stopped with "Number of Payments is required.".

## Which recipients does the checkout ask an address for?
- Those with a line in the cart: `pg_ship_to_active_sql()` (`includes/fn/ecommerce.php`) is appended to the recipient lists of the designer express order (`widgets_cart.php`), `express_order.php`, the classic cart's Checkout (`shopping_cart.php`), `shipping_method.php` and the order preview's check in `submit_order.php`.
- Before, a recipient whose every line was saved got an address form, was sent to by the classic checkout, or stopped the order with "the shipping info is incomplete".
- `pg_order_drop_saved_lines()` deletes such a recipient from the placed order (only one with no line left and no shipping cost), or the order waits for a parcel to it.

Tests: `tests/cart_saved_lines_test.php`, `tests/cart_places_zones_pickup_test.php`. Related: docs/memory/commerce/cart-save-for-later.md, docs/memory/commerce/saved-lines-reorder-hunt.md
