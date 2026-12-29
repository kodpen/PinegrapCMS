---
name: cart-remove-link-name
description: The name of the link that takes a row out of the cart: pg_sw_remove_label(), "Remove (product) from the cart", the icon hidden from screen readers (#18292), saved designs included
module: widgets_attrs, widgets_express_order, widgets_cart
---

## What is the remove link's name?
- `pg_sw_remove_label()` (`includes/fn/widgets_attrs.php`, beside `pg_sw_quantity_label()`): "Remove (product) from the cart", "Remove" without a product.
- Express Order widget: the built-in rows call it; a design's link gets it at render from `_eo_name_remove_link()` (token `__item_remove_label`, exempt in `tools/check_bindings.php`, as is `__item_label_name`), so saved designs need no edit.
- Cart widget: `_apply_shopping_cart_bindings()` calls the same function. The classic express order page's own rows (`get_express_order.php`) call the label; the classic layouts (`includes/templates/`, copied into a site's pages) have a title only.
- A name the design gives (`aria-label`, `aria-labelledby`) is kept. A link with other words of its own is named "(words): (product)", so its name holds what it shows; the product is the token `__item_label_name`, already in the page's language, as a name joined to words is not found by the translation (#23262).

## What does the row's picture say in the cart widget?
- The store's name of the product: an `alt` bound to `__item_name` (the product's code) beside `__item_image` is read as `__item_short_description` at render.

## Why is the icon hidden?
- An icon font's glyph is text: it was the link's whole name and went before `title`. `_eo_hide_icons()` puts `aria-hidden` on it.

Test: `tests/cart_remove_link_name_test.php`.

Related: docs/memory/commerce/express-order-field-labels.md, docs/memory/commerce/cart-line-removal.md
