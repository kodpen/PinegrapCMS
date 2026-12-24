---
name: variant-switch-list-boxes
description: On a product page a picked variant redraws the "Quantity prices" box and the attribute list on the server: the marks, the two API actions, an empty answer (PR #19599)
module: widgets_catalog
---

## Which lists follow a picked variant?
- The "Quantity prices" box ([[product-quantity-prices]]), the attribute list (`product.attributes`) and the cross-sell part. The images list and a bundle's contents still show the product the page opened with.
- Before, the attribute list kept the size or the colour of the variant the page opened with.

## How is a box redrawn?
- The renderer marks the box: the nearest element marked Hide when empty around the first list of its source, else the element holding the list (`_civ_list_part_mark()`): `data-pg-civ-qty-prices` or `data-pg-civ-attributes`.
- `refreshListBox()` (`pg_civ_variants.js`) posts `get_quantity_prices_for_product` or `get_attributes_for_product` (`product[id]`, `widget_id`); `_civ_list_part_html()` draws the box alone with the variant's rows, in the design's own elements, and the script swaps it in.
- An empty answer hides the box (`data-pg-empty-wait`) until a variant has rows; an answer that arrives after another pick is dropped, a failed one leaves the box.
- `settleEmptyBoxes()` leaves both boxes alone: they still hold the rows of the variant before.

Related: docs/memory/designer/variant-switch-page-parity.md, docs/memory/designer/widget-lists-product.md
