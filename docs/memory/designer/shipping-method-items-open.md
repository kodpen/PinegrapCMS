---
name: shipping-method-items-open
description: Shipping Method's recipient_items opened into elements: the list shipping.items, the restriction line and its Remove link, whose address the server prints
module: widgets_shipping_method, widgets_lists_checkout
---

## What was opened?
- The Shipping Method widget's section `recipient_items`, on the model of [[cart-offers-periods-open-blocks]] (#19957): "Convert to design elements" on the section's panel puts a list group in its place, with a row for each item of the recipient: name, quantity, amount and the restriction line. Before, a designer could select or style none of them.
- A saved page keeps its section and the same output; nothing converts by itself. A newly placed Shipping Method widget has the items opened.

## Where do the rows come from?
- The list `shipping.items` ("Items of the recipient"), family `shipping`, offered by the Shipping Method widget alone (`pg_sw_list_shipping_sources()`, `widgets_lists_checkout.php`). The section and the list are drawn from the same rows, read by one query (`_pg_sm_items()`, `pg_sm_items_shown()`).
- `__recipient_items_count` shows the list group only when the recipient has an item.
- The methods stay the widget's own loop area: the items' loop names its source, and only a loop area without one is the main loop, so the items may stand before it.

## How is the Remove link kept whole?
- It is a link element whose address is bound to `__item_remove_url`: the server prints the whole address with the visitor's token, the designer chooses its words, class and place. It stands in the restriction line, which shows only on an item that may not be sent to the recipient's address. A row without a restriction has an empty address; `__item_take_out_url` is every item's, as the classic table prints it.

## Why does the amount carry `text-nowrap`?
- The section keeps a price on one line by a span of its own; the element does it by its class, so an amount with a space in it does not break on a phone.

## How was it checked?
- `tests/shipping_method_items_open_test.php` compares the tree's output with the section's: one item, several, restricted, a gift recipient, options, no price, another currency. On a sandbox with the Japanese yen as base currency, an address in Germany the item may not go to and a gift recipient in Tokyo: the converted page printed the same words and Remove addresses.

Related: docs/memory/designer/shipping-method-widget.md, docs/memory/designer/canvas-closed-blocks-widgets.md
