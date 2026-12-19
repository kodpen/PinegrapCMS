---
name: widget-lists-cart-checkout-hunt
description: Bug hunt of the cart and express order lists (2026-12-19): the mini cart's and express order's product links, the mini cart's remove link coming back with cart_added; what read clean, what was left
module: widgets_lists_cart, widgets_lists_checkout
---

## What was read?
- `includes/fn/widgets_lists_cart.php` (cart.items and the gift card, schedule and product form rows, `pg_sw_list_cart_read()`), `includes/fn/widgets_lists_checkout.php` (offers, suggestions, gift cards and their redemption, recipients, `pg_sw_list_checkout_cart_items()`).
- Their callers in `widgets_cart.php` (cart link, cart widget, express order step 4c), `submit_order.php` and `pg_order_complete_gift_cards()`, `remove_item_from_cart.php`, `remove_gift_card_from_order.php`, the editor starters. Tests: `tests/widget_lists_cart_test.php`, `widget_lists_checkout_test.php`, `widget_lists_cart_checkout_hunt_test.php`.

## Which faults were fixed?
- The mini cart (cart link) and the express order's "Products in the cart" list linked a line to the bare `/<product address>` on a site without a catalog detail page (404), and the mini cart linked a switched-off product's page. Both build the link with `pg_sw_order_item_url()` now, `#` when there is none; the mini cart reads `p.enabled` (`pg_sw_list_cart_read_items()`).
- After an add to cart the page carries `?cart_added=<id>`; the mini cart's × sent the visitor back to that address, so "Product added to cart" showed again right after a removal. The remove link's `send_to` drops `cart_added` (`pg_sw_list_cart_back_uri()`).

## What read clean?
- The cart's order id is the session's, checked as incomplete by `init.php`; remove links carry the CSRF token and both remove scripts check the line or card belongs to the session's order.
- Lines saved for later are left out everywhere; rows are filed under 0 and under their recipient only; every row value is escaped once by the pass, amounts decoded from the stored entity once.
- The cart link prints in a market cart's currency (`pg_order_display_begin()`), amounts from integer minor units.
- Gift card list: each card takes the totals' gift card discount in id order up to its balance at the order's rate, as `pg_order_complete_gift_cards()` redeems; store credit named so, nothing while gift cards are off.
- Applied offers and suggestions match the express order's own sections (same reader, same escaping, same "More Info" fallback).

## What was left?
- The cart widget's own rows still link to a bare address or a switched-off product, and the express order's item query reads no `p.enabled`: issue #17043 (`widgets_cart.php`).
- `__ship_to_item_count` counts lines, not units, as the order view's does; a recipient whose lines are all saved for later is still listed, as in the widget's own recipient loop.
