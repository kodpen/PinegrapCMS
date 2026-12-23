---
name: base-currency-move-priced-before
description: Orders priced before a base currency move and completed after it (BC2c): the rate a market's order keeps, an order preview sent after the move, the commission of a renewal confirmed late
module: base_move_in_flight
---

## What rate does a market's order in a third currency get when it completes around the move?
- Its own rate times the move's only when it was surely sealed against the old base; its own when it was sealed against the new one; 0 (not known) with a Site Log line that names the order when it cannot be told. Never multiplied twice (`workflow/decisions-made-product-298.md`).

## What happens to an order preview opened before the move and sent after it?
- No payment is asked: the cart is priced again and the preview is shown again with a sentence. The server decides, never a form field.

Related: docs/memory/commerce/base-currency-move-in-flight.md, docs/memory/commerce/base-currency-move-balances.md
