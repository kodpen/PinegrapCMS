---
name: offer-every-n-cheapest
description: The "cheapest item" result of an offer: once for every N pieces, only among the products the conditions name; stored target values, how the pieces are picked and charged
module: ecommerce
---

## What can the "cheapest" result do?
- Two switches in the offer editor, both off by default (#20409): "Once for every full quantity" (6 pieces give one, 12 give two) and "Only among the products in the condition". An offer saved before keeps freeing one piece, the cheapest of the whole cart.
- Architect (2026-12-25): both as switches that start off, so no running offer changes, and no new column.

## Where is it kept?
- `offer_actions.discount_product_target`: `cheapest`, `cheapest_each`, `cheapest_group`, `cheapest_group_each` (`pg_offer_cheapest_target_value()`, varchar(20)).
- `pg_offer_action_target()` answers `cheapest` for all four, so a reader asks it and never compares the column; `pg_offer_cheapest_options()` gives the two switches (`repeat`, `group`).

## How are the pieces picked?
- `pg_offer_cheapest_units($offer_id, $offer_action)` answers cart line id => pieces, once per result, for `apply_offers_to_cart()` and `get_best_offer_id()`, for each recipient alone with the scope "Recipient" (`offer-cheapest-recipient.md`); the pure part is `pg_offer_cheapest_pick()`.
- N comes from `pg_offer_rule_counts()`: the required products, the product group and the cart quantity condition. With several, the one filled the fewest times decides (`pg_offer_rule_times()`).
- Only paid pieces fill a further quantity: no gift, no donation, no gift card (`offer-cheapest-gift-card.md`), no line at 0. A rule that asks for one piece never repeats.
- "Only among the products" takes every product a condition names; a rule of a cart quantity alone names none and means the whole cart.
- A line that already carries a discount counts at the price it goes back to: `get_best_offer_id()` is also asked after the discounts are written, when a freed line stands at 0.

## How are they charged?
- As one free piece was: spread over their line, rounded down (`offer-discounted-units.md`). Two free pieces on two lines are two spreads. The order, its papers and a refund read that one unit price.
- Another offer that is better on a line takes that line alone.
- A freed piece may be alone in its recipient (`pg_free_lines_alone()`, #20528): the pieces that earned it are paid for.
- A gift taken from a line whose picked pieces are at part of their price takes the full-price units first (`pg_offer_covered_units()`); so do several gifts of one product (`offer-two-gifts-one-line.md`).

## What do the editor and the API ask?
- Repeating needs a condition of at least 2 pieces, the other switch one that names products or a product group (`_pg_offer_cheapest_switch_error()`, `cheapestSwitchError()` in `offer_editor.js`).
- `/offers`: `repeat` and `from_condition` on `discount_product` with target `cheapest`; refused with another target. The Workspace's new offer takes the same.
- The template "Buy 3 from a group, cheapest is free" turns the second switch on (#20528).
- A product page's quantity prices leave the four values out: the cart decides the line.

Tests: `tests/offer_every_n_cheapest_test.php`.

Related: docs/memory/commerce/offer-discounted-units.md, docs/memory/commerce/offer-donation-lines.md, docs/memory/ui/offer-editor.md
