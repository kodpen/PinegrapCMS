---
name: cart-refused-quantity-designed
description: Designed cart: a quantity that is no whole number (1.5, 2,5) marks its box, keeps the line's quantity and holds Proceed to Checkout on the cart (#19487); the box is text, not number
module: widgets_cart
---

## What does a designed cart do with a quantity it cannot read?
- `cart_action.php` marks `quantities[<order item id>]` with "Please enter a valid quantity.", as the classic cart does ([[cart-posted-quantity]]). The line keeps the quantity it had; the other lines are saved.
- The mark is a form error, so "Cart updated." is not said and Proceed to Checkout stays on the cart.
- An emptied box, a sign, letters and a list are refused the same way; 0 removes the line. A gift line's box is read-only, so a figure posted for it is ignored without a word.
- Before (#19487): the line was skipped without a word, and Checkout went on to the payment with the old quantity.

## What does the box show then?
- What was typed, with the red frame and `aria-invalid`: `pg_cart_refused_qty_box()` writes it on the finished row, for a box bound to `cart_qty` and for the ready-made `__item_qty_input` alike. An emptied box shows the line's own quantity.
- A gift card line over its unit limit marks its box too, with the line's own quantity in it.
- The errors are read from the copy taken before the Messages node prints them (`$_pg_cart_lf_snapshot`); they are gone at the next visit.

## Why is it a text box?
- A number box loses the comma in a browser of another language: "1,5" was sent as 15 (`ui/decimal-boxes-are-text.md`).
- The server reads it with the site's separators: "1.250" is 1250 on a Turkish or German site and refused on an English one, "1,250" the other way round.
- `min` and `step` do nothing on a text box, so the page's stepper script (`_pg_qty_stepper_inline_js()`) holds 0 as the least itself, reads a figure grouped by thousands whole and steps the box with the arrow keys. A `max` the designer gave is kept.

## What do the classic pages do?
- The classic cart, Express Order, order form and product page refuse what they cannot read, but their layouts still draw a number box: "1,5" typed in an English Chromium reaches them as 15.

Tests: `tests/cart_refusals_test.php`.

Related: docs/memory/commerce/cart-posted-quantity.md, docs/memory/commerce/sold-out-refusal-sentence.md, docs/memory/ui/decimal-boxes-are-text.md
