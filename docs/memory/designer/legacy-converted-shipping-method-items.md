---
name: legacy-converted-shipping-method-items
description: The converted shipping method page keeps classic's items table - its own markup around the list shipping.items, with picture, description, price and remove link
module: widgets_shipping_method, widgets_lists_checkout, layout_convert
---

# The items table of a converted shipping method page

## Why does a converted page not draw the widget's short list?

The classic page prints a table with the picture, the description, the price,
the amount and a remove link for every item. The converted page must print the
same, so the layout's own table stays and its rows are the list
`shipping.items`. The section `recipient_items` stays for pages built in the
designer.
