---
name: offer-gift-out-of-stock
description: An offer's gift that runs out while the offer goes on: how many pieces a cart gets, who takes it out and tells the shopper, why no order over the sum could be placed before (#20733)
module: offer_gift_stock
---

## What when the gift runs out?
- `pg_offer_gift_units()` (`includes/fn/offer_gift_stock.php`) counts the gift as a line of the cart by the cart's own check (`check_inventory()`): stock at the order's location, other checkouts' holds, sets, the product's minimum quantity. None left: the gift is not placed. Some left: the shopper gets those.
- A gift already in the cart when it runs out is taken out by the cart's check, which says so once; the offer does not put it back.
- Symptom before #20733: the check took the gift out, the offer put it back, and the notice stopped the purchase each time, so no order over the sum could be placed until the offer was switched off.
- Best offer only: an offer whose gift is out can still win over another offer of its code and then gives nothing. Several recipients: the claim button is still shown.

Tests: `tests/offer_code_gift_test.php`.
Related: docs/memory/commerce/offer-gift-lines.md, docs/memory/commerce/product-off-sale-hunt.md, docs/memory/commerce/stock-holds.md
