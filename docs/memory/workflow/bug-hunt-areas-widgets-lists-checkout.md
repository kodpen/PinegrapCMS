---
name: bug-hunt-areas-widgets-lists-checkout
description: Bug hunt of the express order's designer lists (widgets_lists_checkout.php, 2026-12-06): no fix in its file, the recipients list's stored-address fault opened as #14113, what read clean
module: widgets_lists_checkout
---

## What was read?
- `includes/fn/widgets_lists_checkout.php` (sources, applied offers, gift card redemption, row builder, cart lines in the cart list's shape) and its caller, `_render_system_widget_express_order()` in `includes/fn/widgets_cart.php` (step 4c and the data it passes), against `get_express_order.php`, `apply_offers_to_cart()`, `pg_order_complete_gift_cards()`, `pg_gift_card_applied_discount()`, `_eo_compute_recipient_tokens()`, `pg_sw_list_cart_read()`. Tests: `tests/widget_lists_checkout_test.php`.

## Which fault was found?
- "Recipients in the cart" (`checkout.recipients`) builds its address tokens from the `ship_tos` row only, while the express order prefills the address into the form (address book first) and writes `ship_tos` only on submit: the list shows an empty or old address beside the form's. The fix needs step 4c of `widgets_cart.php`, held by open PR #14110 that day, so it is issue #14113 (pass the form's values the recipient loop reads, `$_eo_lf_rows`).

## What read clean?
- Applied offers: the order discount, the active lines' and the recipients' offers, as the classic page lists them; `apply_offers_to_cart()` resets and rewrites `discount_offer_id`, `order_items.offer_id` and `ship_tos.offer_id` on each view. A line saved for later gives no offer.
- Gift cards: each card takes the gift card discount in the order applied, up to its balance, as `pg_order_complete_gift_cards()` redeems (credit first in the totals changes only the split, not the sum); store credit named "Store credit", its X counts as unticking; nothing while gift cards are off.
- Suggestions: text, page and button label as the classic page draws them.
- Money: `_eo_fmt` (`pg_visitor_money()`), the entity decoded once; a market cart's whole units and own currency are the renderer's.
- Cart lines: price, total, image and product link built as the cart list's own reader builds them.
- A shipping-free order: no recipients, so the recipients list draws no row; an empty cart or no order: the widget returns its empty message before any list is filed.
- Order preview sources (`checkout.periods`, `checkout.ship_tos`, `checkout.lines`, `checkout.line_gift_cards`): their tokens match the rows `pg_op_list_rows()` publishes.
