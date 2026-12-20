---
name: cart-checkout-wording
description: The saved-cart sentence above the ?r= link (no cart label in it) and the cart starter's "Order summary" card heading (#17159, PR #17175).
module: widgets_express_order
---

## What does the sentence above the saved-cart link say?
- "This cart is saved. To return to it later, use this link:", from `_eo_saved_cart_message()` in `includes/fn/widgets_express_order.php`; `_eo_render_saved_cart_link()` takes no argument and prints it for both the express order (`saved_cart_link`) and the designer cart (`__saved_cart_link`). The designer preview of `__saved_cart_link` uses the same `_sdT()` key.
- Before #17159 it was "Your {var:1} is saved. To return to this {var:1} later, please use this link:" with the cart section's label, whose default is "Your cart", so a checkout read "Your Your cart is saved…". That key was removed from the languages.
- A classic layout's own words around `^^__retrieve_order_url^^` are not touched.

## What heads the cart starter's totals card?
- "Order summary" (`_sdT('Order summary')`, the key the checkout's summary uses), on the "Summary Card" of the cart starter in `style_designer.src.js`. It used `_sdT('Excerpt')`, the search result's key, before #17159.
- Only new cart pages get it: a cart page already stored keeps its heading text.

Test: `tests/cart_saved_link_wording_test.php`.
