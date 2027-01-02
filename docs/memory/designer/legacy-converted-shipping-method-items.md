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
`shipping.items` (`_pg_lc_shipping_method_map()`, #24400). The section
`recipient_items` stays for pages built in the designer.

## Which values does only the converted table read?

- Picture, full description, price, stock, pre-order and event words of a row
  (`_pg_sm_lines_whole()`), as the classic page builds them. They are read only
  when the layout prints one of them (`pg_sm_items_whole()`): a page with the
  short list costs no further query.
- Values that hold markup are named in `pg_sw_raw_token_keys()` and in its twin
  `SW_ATTR_MARKUP` of the designer.

## What is said when no method serves the recipient?

- As on the classic page: an error above the step names the line, and the
  shop's "No shipping methods message" (or the built-in sentence) stands in
  place of the methods. `pg_sm_unserved_text()` chooses the line from the codes
  of `get_shipping_methods()`: `line_without_method`, or `no_method_enabled`
  (no method is on for anybody: the first line). A page without the classic
  table keeps the widget's one message.

## Why is the plural heading written twice?

- "Method" with a bound "s" would be a word broken in two elements, and the
  space between them shows. `_pg_lc_text_flags()` writes the word whole in both
  branches when the map names the opposite flag (`opposite`:
  `has_several_shipping_methods` / `no_several_shipping_methods`).
- A bare word wrapped for its flag carries `font:inherit;vertical-align:baseline`:
  a theme may style every `span`.

## And a page with the stock layout?

- It is converted from the stock layout (`pg_layout_type_stock_code()`), not
  from the widget's starter. While the stock layout holds words built in PHP
  that the converter drops, the page stays classic.

## What still differs?

- The header's cart box of a converted page differs by a few pixels; the page
  body was the same picture to 82 pixels in every state measured: both starting
  sites, 1,440 and 390 wide, signed out and in, two recipients, a restricted
  item, no method at all, short and full descriptions.

Related: docs/memory/designer/shipping-method-widget.md, docs/memory/commerce/shipping-forced-methods.md
