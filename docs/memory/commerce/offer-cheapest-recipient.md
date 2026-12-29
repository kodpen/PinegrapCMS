---
name: offer-cheapest-recipient
description: "The cheapest item" with the offer scope "Recipient" (#20541): conditions and the freed piece are each recipient's own; items that are not shipped, a cart without recipients, the Applied Offers list
module: ecommerce
---

## Whose cheapest item does an offer of the scope "Recipient" free?
- Each recipient's who meets the conditions with their own items. Architect (2026-12-25): ""the cheapest item" follows the offer's scope "Recipient", as the screen and the API say".
- Two recipients with three each: one free piece for each. Three and two: one. Three with one each: nothing. "Once for every full quantity" repeats within a recipient. The buyer's own address is a recipient like the others.
- "Allow offer to be applied to multiple recipients" limits a gift alone, as before; no product discount reads it.

## What about items that are not shipped?
- They have no recipient (`ship_to_id` 0), as for a gift (`offer-gift-lines.md`): in a cart with recipients they fill no quantity and are not freed.
- A cart in which nothing goes to a recipient is judged as a whole, as before. So is every cart of a shop that ships to one address, and every offer of the scope "Order".

## How is it worked out?
- `pg_offer_action_target_shippable($offer_action, $ship_tos)` answers 1 for a cheapest target once a line of the cart goes to a recipient; `apply_offers_to_cart()` and `get_best_offer_id()` then ask `validate_offer()` and `pg_offer_cheapest_units($offer_id, $offer_action, $ship_to_id)` for one recipient after another.
- `pg_offer_action_ship_tos()` leaves group 0 out: `validate_offer()` without a recipient answers for the whole order, and an unshipped item would have been freed on its account.
- The designed cart's Applied Offers names the offer once a line took it, so not when only the whole cart meets the conditions and no recipient does ([[cart-applied-offers-taken]]).

Tests: `tests/offer_cheapest_gift_card_recipient_test.php`.

Related: docs/memory/commerce/offer-every-n-cheapest.md, docs/memory/commerce/offer-gift-lines.md
