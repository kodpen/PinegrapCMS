---
name: offer-two-gifts-one-line
description: Two offers that give the same product, both taken from one paid cart line: which pieces they take, at what price they come off, and why the order of the offers does not matter
module: ecommerce
---

## What does the second gift take from a paid line?
- Each piece of the line is given once: the dearest pieces first (full price, then the discounted ones), each only for what is still paid on it (#20465). A piece that already stands at or below the gift's price gives nothing.
- `pg_offer_take_pieces($pieces, $units, $unit_price)` holds that split; `pg_offer_line_pieces()` makes the pieces from the line. A single gift (`pg_offer_gift_line_unit_price()`) and several (`pg_offer_gifts_line_unit_price()`) both ask it.

## How does the second gift know what the first one took?
- A cart row holds one unit price, which does not say. `apply_offers_to_cart()` hands `$gift_lines` to every `apply_offer_gift_to_cart()` of the pass: the line as it stood before its first gift, and the gifts since. Each further gift works the line out again from there.
- Every pass starts by taking the discounts off, so nothing is kept between passes and no column is needed.

## Does the order of the offers change the total?
- No: the gifts are taken cheapest first, whatever order the offers are walked in, so the rounding falls the same way too. Only the offer named on the row is the last one walked.

## What was the symptom?
- Five pieces at 10,00, two of them at half price, and two offers that each give two free: the line cost 0,00 where half a piece (5,00) is still paid. The second gift took both its pieces at the list price.
- The same with ten percent off the whole line: the second gift took 10,00 off a piece charged 9,00.
- A gift at a part of its price, as large as the line or larger, charged every piece the gift's price, the free ones too (#20528): two at 10,00 with one free cost 10,00, and 12,00 with a gift of two at 6,00 each. It is 6,00, as with a gift of one.

## What stayed as it was?
- Any other single gift, and gifts that find enough full-price pieces, charge to the minor unit what they did.
- "The cheapest item" (`pg_offer_spread_unit_price()`) and `get_best_offer_id()` do not ask the split: the first always meets a line whose pieces stand at one price, the second weighs one offer alone, a gift at the product's own price.

Tests: `tests/offer_two_gifts_one_line_test.php`.

Related: docs/memory/commerce/offer-discounted-units.md, docs/memory/commerce/offer-every-n-cheapest.md
