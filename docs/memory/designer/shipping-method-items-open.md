---
name: shipping-method-items-open
description: Shipping Method's recipient_items opened into elements: the list shipping.items, the restriction line and its Remove link kept as the server prints it
module: widgets_shipping_method, widgets_lists
---

## What was opened?
- The Shipping Method widget's section `recipient_items`, on the model of [[cart-offers-periods-open-blocks]]: "Convert to design elements" on the section's panel puts a list group in its place, with a row for each item of the recipient: name, quantity, amount and the restriction line. Before, a designer could select or style none of them.
- A saved page keeps its section and the same output; nothing converts by itself. A newly placed Shipping Method widget has the items opened.

## Where do the rows come from?
- The list `shipping.items` ("Items of the recipient"), of the family `shipping`, offered by the Shipping Method widget alone. The section and the list are drawn from the same rows, read by one query.

## Why does the Remove link stay as the server prints it?
- Its address carries the visitor's token, so it is one element bound to an HTML value: it can be moved, styled around or removed, not taken apart. It stands in the restriction line, which shows only on an item that may not be sent to the recipient's address.

Related: docs/memory/designer/shipping-method-widget.md, docs/memory/designer/canvas-closed-blocks-widgets.md
