---
name: market-cart-donations
description: A donation line in a market cart: a typed amount kept as typed, a fixed price at the market price (#13901, #13904), a reordered one carried from its order's currency
module: market_cart
---

## Why does a donation need its own conversion?
- `add_order_item()` stores a donation's amount as it is given and `update_order_item_prices()` skips donation lines, so the writer must hand over an amount already in the cart's currency; a base figure would stay, printed as the market's currency (100.00 TRY became EUR 100.00).

## A typed donation?
- Kept as typed in a market cart (`pg_market_cart_typed_minor()`, which syncs the cart first); outside one it is divided back into base at the visitor's rate.

## A fixed-price donation (the product's price times the quantity)?
- `pg_market_cart_sync()`, then `pg_market_cart_price($price, $product_id) * $quantity`: the product's fixed market price when it has one, else converted by the market's rule, as the product page prints it.
- The sync comes first because `initialize_order()` writes no market: without it the first line of a new cart is priced in base.
- An amount of 0 (an open-amount donation posted to `catalog_detail.php`) writes no line: the visitor is sent to the product page (#15076, `list-add-to-cart-open-amount-donation.md`).
- Writers: the product page's Add to Cart (`catalog_detail.php`, #13904) and the order form's drop-down layout (`order_form.php`, #13901).

## A donation carried by the order history's Reorder?
- `order_history_reorder.php` syncs the new cart's market first, then writes the old line's amount through `pg_market_cart_carried_amount_for()`: as it is when the old order was charged in the cart's currency, else to base at the old order's `charged_rate` and into the cart at the cart's rate (never the price rule). A line whose old rate is unknown is left out.
- Before, the amount was copied as it was: a 100.00 TRY donation reordered in a euro market's cart became EUR 100.00 (bug hunt, 2026-12-15).

## Tests?
- `tests/market_cart_test.php` `test_market_cart_wiring()` checks the product page's call and that the sync comes before it.
- `tests/order_history_reorder_donation_test.php`: same currency, another currency, whole yen, unknown rate, the Reorder wiring.
