---
name: cart-quantity-limits-offer-gift
description: A product's minimum and maximum quantity hold the lines the shopper buys, never an offer's gift line; pg_cart_line_quantity_limit() is the rule check_quantity() asks
module: ecommerce
---

## Which cart lines does a product's minimum or maximum quantity hold?
- Every active line the shopper put in the cart. `check_quantity()` asks `pg_cart_line_quantity_limit($quantity, $minimum, $maximum, $added_by_offer)` for each: a fixed quantity (minimum = maximum) first, then the minimum, then the maximum; it writes the new quantity and adds the matching notice.
- A line an offer placed (`order_items.added_by_offer` 1, an 'add product' gift) keeps the offer's quantity. The gift-line pass of `apply_offers_to_cart()` writes `add_product_quantity` back on every cart pass (`offer-gift-lines.md`).

## What was the symptom? (#15468)
- An offer giving 1 unit of a product whose minimum quantity is 2: the legacy cart's Checkout ran `apply_offers_to_cart()` and then `check_quantity()`, which raised the free line to 2 at the gift price, so the shopper got a second unit free. `submit_order.php` runs `check_quantity()` with no offer pass, so the next cart pass put 1 back and every checkout bounced on "we require a minimum quantity". A gift above a product's maximum bounced the same way.

## Which uploads are dropped?
- Only a lowered quantity calls `pg_pfu_quantity_lowered()`, once in `check_quantity()` (`product-form-upload-field.md`). Pinned by `tests/cart_quantity_limits_test.php`.
