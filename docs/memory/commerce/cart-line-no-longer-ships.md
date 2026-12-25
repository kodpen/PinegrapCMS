---
name: cart-line-no-longer-ships
description: A product whose Shippable box is switched off while it is in a cart: the line leaves its recipient, address and shipping go, the shopper reads it; not while a payment waits (#18223)
module: cart_product_changes
---

## What happens to the line?
- `pg_cart_take_unshipped_lines()` sets it to `ship_to_id` 0, with the answers of its product form. A recipient left empty goes; a complete one that keeps other lines has its shipping worked out again (`pg_ship_to_after_line_left()`), so an offer's free shipping is weighed for what is left.
- An offer's free gift left with no paid line in that recipient is taken off, as `apply_offers_to_cart()` does; without it the submit refused the order for a gift the next cart pass removes.
- Before, the shopper was asked for an address and a method and paid shipping for a product that is not sent.

## When is it looked at?
- When the cart is priced (`update_order_item_prices()`, after the prices) and in `check_quantity()`, the first check of every cart and checkout page and of the submit. So a switch made while the shopper is on the order preview is met by the submit, which sends them back once.

## What does the shopper read?
- "We have updated your order: … is no longer shipped, so it needs no address and no shipping is charged for it. Please check the total before you continue.", once per product, kept in the session until a page can show it. A line saved for later changes without a word: it is in no total.

## What about an order being paid at a payment service?
- `pg_cart_payment_waits()`: nothing changes on the service's return, nor on a page only opened (GET) while the driver's `payment_state` is in the session. A form the shopper sends from the cart or the checkout ends the wait. The service's own message prices nothing.
- The other changes of the pricing (a new price, a gone line) have no such wait.

Tests: `tests/cart_recipient_kept_right_test.php`. Related: docs/memory/commerce/cart-product-changes-hunt.md, docs/memory/commerce/cart-line-removal.md
