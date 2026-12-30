---
name: design-template-home-own-prices
description: Boutique's edit index, Store's look and Bookshop's staff picks on the home page are product listings; what tells a pin, a number or "Picked by" which product it belongs to; why no total is written
---

## What do the three home pages draw from the shop?
- Boutique: the numbered rows under "In this edit" (widget `home_edit`, group The autumn edit). Store: the pins on the picture and the rows beside it (`home_look_pins`, `home_look`, both reading Home & Living). Bookshop: the three picks beside the book of the week (`home_picks`, group Staff picks of the week).
- Each is a `catalog_listing`; Store's two have `group_navigation` none, as each row is one SKU's, the others show variant sets too ([[catalog-list-variant-sets]]). Name, picture, price and link are the product's own, so a shop that sells in lira shows lira, a renamed product its new name, and a deleted one is gone.
- Before, the rows were words and dollar figures in the template: a Turkish shop read "95,00 $" above cards that said ₺3.599,00 (#18982).

## How is a hand-placed detail tied to its product?
- By the product's SKU with `show_if` (`__name` equals the SKU), never by its place in the list: Store's pins and numbers, Boutique's category word, Bookshop's shelf and "Picked by". When a product is deleted its pin goes with it and the other numbers still point at the right thing.
- A line of Store's look asks for one of the three SKUs (three conditions joined with "any"): without that a deleted piece was followed by the category's next product, which is not in the picture and has no number. To change a piece, change its SKU in the pin, the number and the line.
- A product the operator adds to Boutique's or Bookshop's group has none of these details; the row stays whole without them.
- Boutique's row numbers 01, 02… count the rows (a `0` before `__loop_index`), as they point at nothing. The box "In this edit" is drawn only while the group has a product (`__result_count`).
- The two groups are collections beside the categories, so the shop page shows a sixth card for each.

## Why does Store's look have no total?
- A listing adds nothing up, and a total written by hand is wrong as soon as one price changes. Each row has its own price.

## Why does a staff pick show the description and no quotation?
- Words inside a listing's row are printed for every row, so a sentence there must be bound ([[design-template-loop-text]]), and a product has no field for a bookseller's note. The hand-written quotes went.
- The description is the shop's text, not what the person under "Picked by" said: a plain tinted box, no `blockquote`, no italics, no quote bar. The box goes when the description is empty, and a product that is not one of the three has no "Picked by" line. The book of the week is not in the catalog and keeps its own quote.

Related: docs/memory/designer/design-template-widget-map-test.md, docs/memory/designer/widget-conditions.md
