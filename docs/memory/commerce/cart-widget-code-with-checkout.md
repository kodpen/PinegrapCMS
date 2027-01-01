---
name: cart-widget-code-with-checkout
description: Designer Cart widget: an offer code typed and sent with Checkout or Update is taken as Apply takes it; the box is part of the cart form, two boxes, a design's own button, what Enter presses
module: widgets_cart
---

## What happens to a code typed and not applied when Checkout is pressed?
- `cart_action.php` takes it with Checkout and with Update as with Apply, when it differs from `orders.special_offer_code`: typed, replaced or emptied (which clears the order's code).
- A refused code keeps the customer on the cart with Apply's words ("The coupon "…" is invalid or expired."); the order keeps its code. An accepted one goes on to the checkout page with no notice: any notice holds the checkout.
- Case and outer spaces make no difference (`pg_offer_codes_same()`). A cart with no box posts nothing and keeps its code. Quantities changed at the same time are saved first.
- Before: the box was in a form of its own, so Checkout did not send the code and the customer went on without the offer, unwarned.

## How does the code get there without JavaScript?
- The box and the Apply button carry `form="pg-cart-form-w<id>"`, in the element tree (`_apply_shopping_cart_bindings()`) and in the `__special_offer_code_form` token. The `<form class="pg-cart-coupon-form">` around them stays for the page's CSS. Drawn at request time: no design is saved again.
- The box is named `special_offer_codes[]`: a design may show it twice (phone and wide screen), and `pg_cart_posted_offer_code()` (pure) takes the one that was changed.
- A plain `<button>` a design wrote itself in the coupon form is wired as Apply at request time (`_pg_cart_own_apply_button()`), so it sends the cart form with the quantities ([[cart-buttons-keep-quantities]]). Without such a button (one in custom HTML, one with another name or address) the box (`special_offer_code`) stays in its own form: Checkout does not send the code, and that button sends no quantities.

## What does Enter press in the cart?
- The cart form starts with an Update button of its own, out of sight and out of the tab order. Enter presses a form's first submit button; without it, Enter in a quantity box would press Apply when the code box stands above the Update button, and lose the quantities.
- The form is clipped, not `display:none`: some browsers skip a button that is not drawn.
- Enter in the code box therefore updates the cart and takes the code: two notices, "Cart updated." and "Coupon "…" applied."

Test: `tests/cart_widget_offer_code_checkout_test.php`.

Related: docs/memory/commerce/cart-offer-code-refused.md, docs/memory/commerce/offer-codes-hunt.md
