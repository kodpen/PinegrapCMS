---
name: catalog-detail-lines-keywords-open
description: Catalog Item Detail's product_lines and keywords sections opened into elements: the lists product.lines and product.keywords, where their rows come from, what a picked variant changes
module: widgets_catalog, widgets_lists_product
---

## What was opened?
- The Catalog Item Detail widget's sections `product_lines` (the lines of a group's products, or of the one product) and `keywords` (the product's search words), on the model of [[cart-offers-periods-open-blocks]]: "Convert to design elements" on the section's panel puts elements in the box. Before, a designer could select or style none of them.
- A line is a list item with its name, its price in brackets, the stock message (its first 50 characters) and the pre-order note. A keyword is a link to the search on the catalog page, or a plain word where the site has no catalog page.
- A saved page keeps its section and the same output; nothing converts by itself. The widget's starter holds neither part, as before; a list placed from the palette comes as elements.

## Where do the rows come from?
- The lists `product.lines` and `product.keywords`, family `product`, offered by the Catalog Item Detail widget alone ([[widget-lists-product]]). Section and list are built from the same rows (`_civ_product_line_rows()`, `pg_civ_keyword_rows()`), filed from what the page has read: no query more.
- The keywords' address needs the catalog page: the widget looks for it when the design holds the section or the list.

## Which piece stays whole?
- The price, `__product_line_price_html`: the struck-through price, the price to pay and "Tax included" are one value that is markup, as the product's own price is.

## What happens to the box?
- It keeps its classes and conditions, and takes `pg-hide-if-empty`, which the section gave it on the page: a product without keywords leaves no empty card. A paragraph, heading or list box becomes a `div`, as the page prints it.

## What does a picked variant change?
- Nothing in either part, opened or not: the lines are the whole group's, the keywords those of the product the page opened with.

## What stays closed?
- `group_tree`, in the catalog and here: a nested tree made from the request.

## How was it checked?
- The test compares the opened parts with a copy of the sections' code before the change. On a sandbox: unconverted pages byte-identical to the old code, converted ones the same words and links and the same number of queries, with prices including tax, an offer, a sold-out and a disabled variant, Turkish and English.

Test: `tests/catalog_detail_lines_keywords_test.php`. Related: docs/memory/designer/canvas-closed-blocks-widgets.md, docs/memory/designer/widget-own-boxes-once.md
