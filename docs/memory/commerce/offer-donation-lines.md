---
name: offer-donation-lines
description: Donation lines and offers: never the cheapest item, never discounted by a product offer, not counted toward "cart quantity", their typed amount kept when offers are taken off the cart (#987, PR #1259)
---

## How do offers treat a donation line?
- A donation line (`products.selection_type = 'donation'`) carries the amount the visitor typed in `order_items.price`; the donation product's own price is usually 0.
- `pg_offer_cheapest_line_units($lines, $units)` (pure, behind `pg_offer_cheapest_units()`) skips money lines (`pg_offer_line_is_money()`: donations and gift cards, `offer-cheapest-gift-card.md`), lines an offer added and free lines; a tie goes to the lowest row id.
- `pg_offer_action_targets_item()` answers false for a donation, so no `discount product` action (cheapest, product or group target) takes it, in `apply_offers_to_cart()` and in `get_best_offer_id()` alike. Both cart queries select `products.selection_type AS product_selection_type` for it.
- `pg_offer_cart_quantity()` reads the lines joined with `products` and lets the pure `pg_offer_counted_quantity($lines)` sum them: donations are not pieces toward a "cart quantity" condition. A line whose product was deleted still counts.
- `pg_offer_restored_line_price()` is the price the start of `apply_offers_to_cart()` puts back on a line an offer discounted: the member's agreed price or the list price, and null for a donation, whose price is left alone (only `offer_id` and `discounted_by_offer` are cleared). `update_order_item_prices()` already skipped donations.

## What does a donation still count toward?
- An offer's required subtotal (`get_order_subtotal()`, `validate_offer()`) and the step of a stepped order discount: the visitor pays it. The order discount itself is worked out and shared without the donation (`order-discount-donation.md`).
- An "add product" gift that names the donation product would still take the donation line. That is operator configuration and is not handled.

## What was the symptom? (#987)
- "Buy 2, cheapest free" with Y x2 at 10,00 and a 5,00 donation picked the donation as the cheapest item and set it to 0; Y stayed at full price.
- When the offer stopped applying, the reset wrote the donation product's price (0) back: the 5,00 was lost. A donation typed again in the cart kept `discounted_by_offer = 1` and the next pass zeroed it again.
- Once a donation could no longer be the cheapest item, counting it toward "buy N" let a 0,01 donation complete the condition and free a real product ("buy 3": X 20,00 + Y 10,00 + 0,01 donation made Y free, total 20,01). `cart_action.php` accepts any donation above 0.
- A line already zeroed by the old code keeps its 0 until the visitor types the amount again; nothing restores it.

## What is still open?
- The cheapest item can still be a subscription line, which is then free in every period. Whether that is wanted is an offer decision; not changed.

Related: docs/memory/commerce/order-discount-donation.md, docs/memory/commerce/offer-discounted-units.md, docs/memory/commerce/offer-gift-lines.md, docs/memory/commerce/cart-widget-rows-and-groups.md
