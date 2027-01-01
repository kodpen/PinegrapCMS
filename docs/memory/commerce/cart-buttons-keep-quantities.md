---
name: cart-buttons-keep-quantities
description: Every button that sends the cart form, and the remove links of the cart and payment pages, save the quantities just typed first; which buttons send none, why an untouched box is skipped
module: cart_posted_lines
---

## Which buttons save a quantity typed and not updated? (#24278)
- Designed cart (`cart_action.php`): Update, Proceed to Checkout, Apply of the offer code, save for later and bring back. The whole cart form is saved as Update saves it (quantities, donation amounts, product form answers, gift card recipients, schedules), then the button does its own work.
- So an offer code's least amount is judged on the quantities just typed, and a refused code keeps them too.
- Classic cart and Express Order (classic and designed): every button of the form already did; "Complete Order" with a changed quantity or code comes back with the new total.
- "Complete Order" with a changed donation amount does so too: "Your amount has been updated. Please review the new total and submit the order again." (`pg_cart_donations_changed()`). Before, the order was placed at the old amount.
- Before, Apply on the designed cart took the code and dropped the quantity. The published 2026.4 has it.

## What about the remove links?
- Remove (a line, or a gift card on the payment page) is a link. `pg_cart_remove_link_script()` follows it as a post with the boxes that were changed, and `pg_cart_posted_lines_keep()` saves them before the line leaves; the leaving line's own box is not sent and not read.
- The script is drawn by the cart and Express Order widgets and by both classic pages. With nothing typed the link is the plain one.
- With JavaScript off a link can send no box: the line goes and the typed figure is lost, as before.

## What happens to a quantity that cannot be taken?
- The line keeps its quantity and its box says why, as with Update ([[cart-refused-quantity-designed]]); the offer code is still taken.

## Why does Apply skip a box nobody touched?
- The cart form carries `quantities_drawn[<id>]` and `donations_drawn[<id>]`; a button other than Update and Checkout writes only boxes that differ from them (`pg_cart_boxes_touched()`), so a tab left open does not put its old figure over a newer one.
- "Cart updated." stands beside such a button's own notice only when a line did change: a notice holds the checkout.

## Which buttons send no quantities?
- Those of a form of their own: Add of a campaign gift, quick add, the currency switch, and an offer code form whose button is written in custom HTML. What was typed in the cart is not in their post.
- `checkout_to` is a field of the cart form alone: without it `cart_action.php` reads no line from such a post. Saving it as an empty cart form would reset the chosen payment schedules.

## Where is it written?
- `pg_cart_posted_lines_save()` in `includes/fn/cart_posted_lines.php`, for the designed cart and the remove links; `shopping_cart.php` and `express_order.php` keep their own loops.

Tests: `tests/cart_buttons_keep_quantities_test.php`.

Related: docs/memory/commerce/cart-widget-code-with-checkout.md, docs/memory/commerce/cart-line-removal.md, docs/memory/commerce/express-order-method-and-quantities.md
