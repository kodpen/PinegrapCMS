---
name: offer-repeating-hunt
description: Bug hunt (2026-12-25, #20528) of offers that repeat for every N pieces and free the cheapest of the group: a freed piece alone in its recipient, the group template, what read clean, what was left
module: ecommerce
---

## Which area and files?
- The "cheapest" result with its two switches (`offer-every-n-cheapest.md`) and two gifts of one product (`offer-two-gifts-one-line.md`): the offer editor and list, the cart, checkout, the order, its invoice, the refund function, the API and the Workspace's new offer.

## What was fixed?
- With several recipients, "3 for 2" sent to three addresses could not be ordered: the freed piece stood at 0.00 alone in its recipient and Checkout asked for a paid item beside it. `pg_free_lines_alone()` (pure) and `pg_cart_free_lines_alone()` now answer for `shopping_cart.php` and `submit_order.php`: a piece the shopper chose and a "cheapest" result freed may travel alone. A gift, a free product and a product another offer made free still need a paid line.
- The template "Buy 3 from a group, cheapest is free" freed the cheapest item of the whole cart, a 1.00 bag beside three products of the group. It now turns "Only among the products in the condition" on. Offers saved before are not changed.
- A gift at a part of its price, as large as the line, charged pieces that were free already: `offer-two-gifts-one-line.md`.

## What read clean?
- On a sandbox: every second bottle half price for 1 to 5 pieces, an amount off every third, a product offer, a gift, an order discount and a second offer of the same code beside it, one product on two lines, lines saved for later. A second pass changed nothing.
- An order of five at 10.00 and one at 5.00: 40.00 plus 3.30 tax in the cart, at checkout, on the receipt, the order and its ERP invoice.
- Edit Offer and All Offers at 1440 and 390 px, light and dark; quick edit and Duplicate keep both switches; the API's answer and a Workspace proposal take them as true, false, 1 or 0.
- A member's agreed prices (10% off all, one product at 3.00) and a bundle in the condition, which counts as one piece. Half price on a piece whose agreed price is already below half gives nothing: the two never stack.
- The refund estimate of that order in two parts comes to its 43.30.
- In the code: market currencies, prices that hold their tax, a repeated order (offers are weighed again), Create Order (applies no offer).

## What was left?
- #20540 (a gift card as the cheapest item) and #20541 (the scope "Recipient") were decided and fixed afterwards: `offer-cheapest-gift-card.md`, `offer-cheapest-recipient.md`.
- `pg_offer_covered_units()` works the count out of a rounded average: on a long line with a small discount (30 pieces of 1.00, every third 10% off) it reads 12 for 10. It matters only when a gift takes more pieces than stand at full price.

## What was not walked?
- A return on its screen, the order's e-mail, the designer's cart widget.

Tests: `tests/offer_free_piece_alone_test.php`, `tests/offer_every_n_cheapest_test.php`.

Related: docs/memory/commerce/offer-every-n-cheapest.md, docs/memory/commerce/offer-two-gifts-one-line.md, docs/memory/commerce/offer-screens-hunt.md
