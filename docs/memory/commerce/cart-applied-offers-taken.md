---
name: cart-applied-offers-taken
description: Which offers the designed cart's "Applied Offers" names: those a line, the order or a delivery took, by the reader of the designed checkout; one mark a line, the gift taken from a discounted line
module: widgets_cart, widgets_lists_checkout
---

## Which offers does "Applied Offers" name in the cart?
- Those the cart took: `order_items.offer_id`, `orders.discount_offer_id` and `ship_tos.offer_id`, the three marks `apply_offers_to_cart()` has written by then. The cart asks `pg_sw_list_checkout_applied_offers()`, the reader of the designed checkout, for the box, the list `cart.offers` and the count `__applied_offers_count`.
- The classic cart, both checkouts, the order page, View Order and the storefront API (`pg_order_used_offers()`) read the same marks, so all name the same offers. The mini cart names none.
- An offer whose conditions are met and which gave nothing is not named: a lower quantity step, a product discount another offer beats, a member's agreed price that is lower, one of several offers of a code with "only the best offer".
- A gift that waits for the shopper stands in the campaign gifts box (`__pending_offers`), as before, never here.
- An offer on the delivery is named once the delivery took it, so after a shipping method was chosen: the cart's Total holds the lowered cost by then.

## What was the symptom? (#22997)
- Quantity prices of 10, 20 and 50 pieces as offers of their own: with 50 pieces the box named all three, the price held the 50 step alone. The widget worked out a second list, every offer whose conditions were met and whose product was in the cart, and never asked whether a line took it. It left delivery offers out of that list and of the marks it read.
- That list is gone, and with it `pg_offer_cheapest_applies()` and `pg_offer_tier_percentage()`, which only it asked.

## What does one mark a line not say?
- A cart line holds one offer. When a gift is taken from a line another offer already lowered ([[offer-discounted-units]]), the gift's offer stands on the line and the first one is named nowhere, though the price holds both. So it is on every screen and on the order; naming both needs a second mark in the table.

Tests: `tests/cart_applied_offers_taken_test.php`.

Related: docs/memory/commerce/order-page-names-offers.md, docs/memory/commerce/offer-order-discount-ladder.md, docs/memory/designer/cart-offers-periods-open-blocks.md
