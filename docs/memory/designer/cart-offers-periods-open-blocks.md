---
name: cart-offers-periods-open-blocks
description: Shopping cart's applied offers and recurring totals opened into elements: the lists cart.offers and cart.periods, the flags they stand on, why the offers are not printed a second time
module: widgets_cart, widgets_lists_cart
---

## What was opened?
- The shopping cart's sections `applied_offers` and `payment_periods`, on the model of [[checkout-open-blocks]]: "Convert to design elements" on the section's panel puts the box, its heading, the offers' lines, and the table with a row for each payment period in its place. Before, a designer could select or style none of them.
- A saved page keeps its section and the same output; nothing converts by itself.

## Where do the rows come from?
- The lists `cart.offers` and `cart.periods`, of the family `cart` ([[widget-lists-cart]]), filed from what the widget has already read for its sections: no query more, and none of them in a tree without the lists.
- The offers are the ones the cart's own box names: those applied, then those the cart has earned by itself. The amounts are the cart's own; nothing is counted again.

Related: docs/memory/designer/cart-open-blocks.md, docs/memory/designer/canvas-closed-blocks-widgets.md
