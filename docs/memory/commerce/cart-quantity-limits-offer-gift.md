---
name: cart-quantity-limits-offer-gift
description: A gift line's quantity follows only its offer: no product minimum or maximum (pg_cart_line_quantity_limit()) and no quantity posted from a cart screen (pg_cart_line_takes_posted_quantity()) changes it
module: ecommerce
---

## Which cart lines does a product's minimum or maximum quantity hold?
- Every active line the shopper put in the cart. `check_quantity()` asks `pg_cart_line_quantity_limit($quantity, $minimum, $maximum, $added_by_offer)` for each: a fixed quantity (minimum = maximum) first, then the minimum, then the maximum; it writes the new quantity and adds the matching notice.
- A line an offer placed (`order_items.added_by_offer` 1, an 'add product' gift) keeps the offer's quantity. The gift-line pass of `apply_offers_to_cart()` writes `add_product_quantity` back on every cart pass (`offer-gift-lines.md`).

## Does Max. Quantity count for the order or for each recipient? (#19238)
- For each recipient. Architect (2026-12-24): each recipient of an order gets the limit of its own, because a shop that sends gifts means "at most 1 a parcel"; nothing adds up the lines of a product, unless its limit counts the customer's earlier orders (`customer-quantity-limit.md`).
- The product screen always says under Max. Quantity what the limit counts: "Counted for one order, not for a customer over several orders.", and "Counted for each recipient of one order, …" where the shop ships to several recipients (`ECOMMERCE_SHIPPING` on, `ECOMMERCE_RECIPIENT_MODE` `multi-recipient`).

## What was the symptom? (#15468)
- An offer giving 1 unit of a product whose minimum quantity is 2: the legacy cart's Checkout ran `apply_offers_to_cart()` and then `check_quantity()`, which raised the free line to 2 at the gift price, so the shopper got a second unit free. `submit_order.php` runs `check_quantity()` with no offer pass, so the next cart pass put 1 back and every checkout bounced on "we require a minimum quantity". A gift above a product's maximum bounced the same way.

## What does a quantity posted from a cart screen do to a gift line?
- Nothing: the line keeps the quantity its offer sets. Architect (2026-12-15): only the rule that gives a gift line decides its quantity.
- `pg_cart_line_takes_posted_quantity($posted, $added_by_offer)` is the rule: a line with `added_by_offer` 1 takes only 0, every other line takes the posted value. The designer cart widget's Update and Checkout (`cart_action.php`), the classic cart (`shopping_cart.php`) and the express order's quantity boxes (`express_order.php`) skip the line and go on with the rest of the update.
- 0 still takes the gift out. The two carts record it as refused (`pg_cart_remove_line()`, `cart-line-removal.md`, `offer-gift-refusal.md`); the express order removes it with `remove_order_item()`, so the next offer pass puts it back. An unreadable box on a gift line is ignored, with no error.
- "Complete Order" is not held back by a figure posted for a gift line: `pg_express_order_quantities_changed()` asks the same rule.
- Adding the gift's product never raises the gift line: `add_order_item()` raises only the shopper's own line (`cart-line-removal.md`).
- Pinned by `tests/cart_gift_line_quantity_test.php`.

## Which uploads are dropped?
- Only a lowered quantity calls `pg_pfu_quantity_lowered()`, once in `check_quantity()` (`product-form-upload-field.md`). Pinned by `tests/cart_quantity_limits_test.php`.
