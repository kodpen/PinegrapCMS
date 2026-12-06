---
name: bug-hunt-areas-widgets-lists-cart
description: Bug hunt of the cart list widget (widgets_lists_cart.php, 2026-12-06): the cart link's subtotal and mini cart converted twice in a market cart, fixed; what read clean and what was left
module: widgets_lists_cart
---

## What was read?
- `includes/fn/widgets_lists_cart.php` (the six cart sources, `pg_sw_list_cart_rows()` and its gift card, schedule and product form row builders, `pg_sw_list_cart_read()`), its callers in `includes/fn/widgets_cart.php` (the cart widget's item loop and publish, `_render_system_widget_cart_link()`), `remove_item_from_cart.php`, the market cart display (`pg_market_cart_drawn()`, `pg_order_display_begin()`, `pg_visitor_price()`). Tests: `tests/widget_lists_cart_test.php`.

## Which fault did it fix?
- In a cart kept in a market's currency (`market-cart.md`), the cart link's Subtotal and every price of its mini cart were converted and rounded a second time: the lines are already in the market's currency, but the cart link was not drawn inside the order's display as the cart widget is (`pg_market_cart_drawn()` in `designer.php`).
- A 30,00 EUR line on a TRY site showed about 0,90 EUR in the header. `_render_system_widget_cart_link()` now runs `pg_order_display_begin($order_id)` around the subtotal and the mini cart read, without `pg_market_cart_sync()` (a header on every page only reads).

## What read clean?
- Prices: integer minor units, line total `price × quantity` on integers, the symbol decoded once for the escaping pass; the effective (post-offer) price as the cart widget's list gives it.
- Lines saved for later left out by both the count and the list; rows filed under 0 and under each recipient; ordered as the cart orders them.
- Remove link: own CSRF token, back to the page through `pg_safe_redirect_path()`; a gift an offer added is remembered as refused.
- Gift cards (one row per unit, at most 100), the schedule row only for a product the customer may set, product form keys staying digits.
- A background render (SEO score, search index) reads no visitor's cart.

## What was left?
- The mini cart shows no strike-through price for a discounted line and no recurring or gift card marks: the list's tokens never offered them, a feature, not a fault.
