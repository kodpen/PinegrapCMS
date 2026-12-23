---
name: express-order-quantity-box-width
description: Express Order widget: the quantity box between − and + keeps a floor of 4em, so its number is seen at a large browser text size; why 4em, which own width wins, what the table does then (#18000)
module: widgets_express_order
---

## Why could the quantity not be seen?
- The box stands between two buttons in an input group, where Bootstrap sets `width: 1%; min-width: 0`. The column is as narrow as its content allows and the buttons grow with the text, so the box gave way: at 1,280 px with a 24 px browser text size it was 26 px wide, only its padding. With the usual size at 1,440 px a three-digit quantity was cut.

## What holds it open now?
- `_eo_quantity_box_floor()` gives `min-width:4em`. `_eo_name_unlabelled_walk()` writes it on every `quantity[…]` box of the designer's tree as it is drawn, so saved pages need no rebuild; the built-in rows (`_eo_render_cart_summary()`) carry it too.
- 4em is the smallest floor that shows three digits beside the browser's own arrows at both text sizes; 3.25em showed one digit at the usual size.
- The layout's own `min-width` or `width` wins, from the Style panel (`inlineStyle`) or a `style` attribute. A width in percent does not: it shrinks with the cell.
- A donation's amount box keeps the floor and has the whole group, its buttons are taken away.

## What does the table do at a large text size?
- At 1,280 px and 24 px text the columns no longer fit beside the summary card: the table scrolls sideways inside its own `table-responsive` (about 58 px), the page does not. Any floor that shows even one digit does that (32 px at 2.75em).
- The Shopping Cart widget's starters have a wide box and did not need a floor.
