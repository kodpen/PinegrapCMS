---
name: bug-hunt-areas-gift-card-recipients
description: Bug hunt of the order preview's gift card recipient check (2026-12-09): the check skipped with Accept gift cards off; what read clean, what was left
---

## What was read?
- `includes/fn/gift_card_recipients.php`, its call in `order_preview.php`, `tests/gift_card_recipients_test.php`, and beside them the recipient saves of `shopping_cart.php`, `cart_action.php` and `express_order.php` and `pg_order_complete_line_gift_cards()` in `includes/fn/order_completion.php`.

## What was fixed?
- With Site Settings › Ecommerce "Accept gift cards" off, the order preview skipped the recipient check (`ECOMMERCE_GIFT_CARD == true` in its guard). The switch is about paying with gift cards: the carts draw the recipient fields and completion issues one card per unit from `products.gift_card` alone.
- So a store selling gift card products with the switch off still placed orders whose cards had no recipient. The guard now asks only that the page is not a payment return (`commerce/gift-card-recipient-check.md`).

## What read clean?
- Quantity above one, raised or lowered after the recipients were given: each unit `1 .. pg_order_gift_card_count(quantity)` is asked for, rows past a lowered quantity are ignored, a row of another unit does not stand in.
- A removed line or one saved for later: not read, as completion does not read it (`pg_order_item_active_sql()`).
- An empty, malformed or spaces-only address counts as missing; a product whose gift card flag was turned off issues no card and asks for none (both sides join `products.gift_card`).
- A free gift card: completion issues it as any other, so it needs its recipient too. No money is counted in the check.
- The error is the order-level one on the order preview, as the gift card unit limit's error in `submit_order()` is.

## What was left, and why?
- The check trims the address before validating; completion stores the row as saved. All three carts refuse or trim padded addresses before they save, so no saved row differs today.
