---
name: cart-refused-quantity-designed
description: Designed cart: a quantity that is no whole number (1.5, 2,5) marks its box, keeps the line's quantity and holds Proceed to Checkout on the cart (#19487); the box is text, not number
module: widgets_cart
---

## What does a designed cart do with a quantity it cannot read?
- `cart_action.php` marks `quantities[<order item id>]` with "Please enter a valid quantity.", as the classic cart does (`cart-posted-quantity.md`). The line keeps the quantity it had.
- The mark is a form error, so "Cart updated." is not said and Proceed to Checkout stays on the cart.
- Before: the line was skipped without a word, and Checkout went on to the payment with the old quantity.
