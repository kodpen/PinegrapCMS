---
name: widget-lists-cart
description: The cart as a list (W11): cart.items in the cart link (mini cart) and the cart widget, its key, tokens, where rows are read, the editor's mini cart starter, what is left
module: widgets_lists_cart
---

## What does the cart list give?
- `cart.items` (`includes/fn/widgets_lists_cart.php`, engine [[widget-lists]]), family `cart`, offered by `cart_link` (a mini cart in a header's dropdown or offcanvas) and `shopping_cart` (a read-only summary beside the cart's own editable rows). Lines saved for later are left out (`pg_order_item_active_sql()`).
- `cart.item_gift_cards` (shopping_cart only) draws a gift card line's controls ([[widget-default-parts-cart-gift-card]]); `cart.item_schedule` a line's payment schedule controls ([[widget-default-parts-cart-schedule]]).
- `cart.offers` and `cart.periods` (shopping_cart only): the applied offers and the recurring totals ([[cart-offers-periods-open-blocks]]).
- Opt-in: a tree without it renders byte-identical; the cart's loop and its recipient and recurring bands stay.

## Which key and tokens?
- Key `__ship_to_key`, as the order lists ([[widget-lists-order]]): both renderers fill it `0` (the whole cart); rows are filed under 0 and under each line's recipient, ready for a recipients list.
- Tokens are the cart loop's names: `__item_id`, `__item_name`, `__item_short_description`, `__item_qty`, `__item_price`, `__item_total`, `__item_image`, `__item_image_alt` (short description, else the name).
- `__item_url`: `#` for a removed or switched-off product or without a detail page: mini cart and express order build it with `pg_sw_order_item_url()`. `__item_remove_url`: remove_item_from_cart.php back to the page without `cart_added`, with the CSRF token. No quantity input, no HTML blocks: list rows are escaped.

## Where are the rows read?
- The cart widget publishes from its own `$items` (no query), before its static values. The cart link reads them only when its tree drew the list (`pg_sw_list_cart_read()`: one query, mapped by the pure `pg_sw_list_cart_read_items()`, prices with the link's currency symbol).
- A cart in a market prints its mini cart and the link's Subtotal as they are, in its currency: the cart link runs `pg_order_display_begin()` around both, as the cart widget runs `pg_market_cart_drawn()`; before, they were converted a second time.

## What does the editor give?
- Palette "Lists in a record": Products in the cart; `_sdOrderListStarter('cart.items')` lands a flush list group: a 48px picture, the display name linked, quantity × price, a × remove link with an aria-label. Never in the cart widget's item loop (amber band there).

## What does an empty cart show?
- A cart tree without the `has_items` flag (the editor's starter) shows `pg_cart_empty_state_html()`: the message as a neutral paragraph and a Continue Shopping button to `pg_wishlist_widget_shop_url(0)` (no button without a shop page), then the quick add box. The message is not a liveform notice any more, so the Messages area shows only what the last action left. It showed a green success alert and no way back to the shop (#3331 item 3, PR #3575). Trees with `has_items` are unchanged.

## What is not done yet?
- The express order offers `cart.items` too, beside its own lists ([[widget-lists-checkout]]). Totals per recipient and an update without a page load (the mini cart is drawn per request) are not done. A browser round is owed.
