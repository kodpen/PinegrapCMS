---
name: offer-cheapest-gift-card
description: A gift card or donation is never the piece "the cheapest item" frees and fills no quantity of such an offer (#20540); pg_offer_line_is_money(), which kinds of money line exist, what other offers count
module: ecommerce
---

## May "the cheapest item" free a gift card?
- No. Architect (2026-12-25): "a gift card is never the piece "the cheapest item" frees and does not count toward the pieces, as a donation. The same for any line that is money in another form (a deposit, a top-up of credit)."
- `pg_offer_line_is_money($line)` answers it for every offer path: `products.selection_type = 'donation'` or `products.gift_card = 1`. A new kind of money line is added there.

## Which kinds of money line exist in a cart?
- Gift card products (Givex cards too, the same product switch) and donations.
- A booking's deposit and a form's fee are orders of their own, written beside the cart (`booking-deposits.md`): no offer is worked out on them. No product sells store credit.

## What does such an offer count?
- `pg_offer_frees_cheapest($offer_id)`: one of its results is "the cheapest item". Then the required products, the product group, the cart quantity and the up-sell's trigger leave money lines out: `items_only` of `check_for_products_in_cart()` and `pg_offer_cart_quantity()`.
- So two products and a card do not fill "Buy 3", and the up-sell message of a trigger of 1 shows with two products, not with one and a card. The message is the shop's own text; no screen works out the missing number.
- A condition that names only a gift card product is never met for such an offer.

## What stayed as it was?
- An offer with any other result counts a gift card as a piece, and a product discount that names the card product still lowers it (and the card's balance): that is set up on purpose.
- An offer's subtotal condition counts the card's price.
- Saved orders and cards already issued are not worked out again. An open cart is, at its next view.

## What was the symptom?
- 20,00 + 15,00 + a gift card of 10,00 under "Buy 3, cheapest is free": the card stood at 0,00 and would be issued with no balance (`gift-card-issued-value.md`); with "Once for every full quantity" three cards of 25,00 stood at 16,66 each.

Tests: `tests/offer_cheapest_gift_card_recipient_test.php`, which runs `apply_offers_to_cart()` over carts in SQLite (`tests/helpers/offer_cart_run.php`; use it for the next offer test).

Related: docs/memory/commerce/offer-every-n-cheapest.md, docs/memory/commerce/offer-donation-lines.md, docs/memory/commerce/gift-card-overview.md
