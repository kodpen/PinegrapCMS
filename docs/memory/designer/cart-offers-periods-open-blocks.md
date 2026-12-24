---
name: cart-offers-periods-open-blocks
description: Shopping cart's applied offers and recurring totals opened into elements: the lists cart.offers and cart.periods, the flags they stand on, why the offers are not printed a second time
module: widgets_cart, widgets_lists_cart
---

## What was opened?
- The shopping cart's sections `applied_offers` and `payment_periods`, on the model of [[checkout-open-blocks]]: "Convert to design elements" on the section's panel puts the box, its heading, the offers' lines, and the table with a row for each payment period in its place. Before, a designer could select or style none of them (#19463).
- The `applied_offers` content element of the shop templates opens the same way. A newly placed cart widget has the offers opened; its starter holds no payment periods, as before.
- A saved page keeps its section and the same output; nothing converts by itself.

## Where do the rows come from?
- The lists `cart.offers` and `cart.periods`, of the family `cart` ([[widget-lists-cart]]), filed from what the widget has already read for its sections: no query more, and none of them in a tree without the lists.
- The offers are the ones the cart's own box names: those applied, then those the cart has earned by itself. The amounts are the cart's own; nothing is counted again.
- Order Preview, Express Order and the cart share the row makers `pg_sw_list_offer_rows()` and `pg_sw_list_period_rows()`. The mini cart and Express Order are not offered the two lists.

## What do the pieces stand on?
- The box shows when `__applied_offers_count` is above 0; the heading is the plural one above 1, else the singular. The table shows while `has_recurring_products` is set.
- Parts: `pg_cart_part()` and its twin `_sdCartPart()`.
- The period's sentence ("Monthly Subtotal:") is a `span` inside the row's `th`, not the `th` itself: the canvas draws a cell in a list row by its children alone, so the words of a sentence on the cell were missing there while the site printed them.

## Why are the offers not printed twice?
- A cart whose tree has no `applied_offers` content element gets the offers box added by the widget, so an old page still names them. A tree that holds the `cart.offers` list is left out of this.
- A tree with the *section* `applied_offers` still gets both, the section and the added box: saved pages keep their output, and the fault is issue #19484. Converting the section ends it.

## How was it checked?
- `tests/cart_closed_blocks_test.php` compares the opened tree's words with the builders' output for no offer, one, several, a recurring line and no line; `tests/widget_lists_cart_test.php` the rows and a tree without the lists.
- Sandbox cart with a monthly and an annual plan, an offer code added and removed, and Turkish lira: unconverted pages byte-identical to the old code, converted ones the same words, the same number of queries.

Related: docs/memory/designer/cart-open-blocks.md, docs/memory/designer/canvas-closed-blocks-widgets.md
