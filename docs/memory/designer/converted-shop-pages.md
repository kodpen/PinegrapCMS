---
name: converted-shop-pages
description: A classic shop list or product page turned into a widget (setting classic_page) draws what classic drew: blocks, options, groups, comments; the measurement
module: catalog_classic_page, layout_convert, widgets_catalog
---

## Which blocks does a converted shop page carry?
- Those the classic page draws, each on classic's own condition. `pg_layout_convert()` sets `classic_page` in the widget's settings (map option `classic`); the breadcrumb, "Frequently bought together" and the variant picker are added to no such widget (`pg_sw_default_parts_apply()`, in the editor too). They stay in the palette.
- Without the setting a widget draws as before, one converted by hand earlier too.
- Both layout sources are converted: the page's own file, else the stock layout (`pg_layout_type_stock_code()`), never the starter. The bulk move and "Convert to design elements" build one tree.

## What does classic_page change in the shop list?
- Order by the shop's order then SKU, 120 a page, no filter chips, classic's price markup, `previous_url_id` in every card's address (the product page's back button reads it).
- The category menu is one flat list in the theme's own `<ul>` (`pg_classic_page_groups()`), in both widgets; a search marks no group. The anchor a layout ends its group links with (`#catalog-top`) is the setting `group_anchor`.

## And in the product page?
- A group shows its own words, picture and price range until one variant is chosen; a variant's own address shows that product alone.
- The layout's option row is kept, bound to section `variant_row`; it opens with the option of a refused add to cart, else the only one, else the group's default option.
- Classic's own scripts run: `software.init_product_attributes()` and, for the element bound to section `cross_sell`, `software.cross_sell.init()`. The first finds a value by a class the renderer gives each bound element (`pg_classic_page_hooks()`), so an element added again works. The cross-sell item's inner classes and `clear` come from the layout alone.
- "Item:" shows under flag `has_product_row`: a group without attributes, never one product.
- A page that does not sell (its "allow to add" setting off) gets `show_only`.

## Where are the comments?
- In the review form a signed-in member has the login name, as on the classic page (`pg_comment_page_designed()`).
- With the page's comments on at the conversion, a comments block stands on the page behind the widget, the share buttons and the RSS icon, in the classic order. Pages converted before have the block at the end of the widget's tree; the site draws it after the widget's form (a form inside a form is dropped by browsers).
- A footer's region of another page no longer keeps that block empty on a catalog or catalog detail page (`get_page_content.php`).

## What was measured? (2027-01-01)
- Both starting sites, 1,440 and 390 px: 5 lists, a group in a list, a search without a result, 3 product pages with 5 kinds of item each (one product, out of stock, group with a default option, group without one, group without attributes), with a review and orders: the same. Also signed in (1,440 px), with a filled cart, and on the stock layout (English site).
- Choosing and clearing an option, four adds to the cart and the back button answered alike.
- Serve jQuery from a local copy: classic pages load it from `code.jquery.com`, and with every other host blocked classic runs no script (no picture, no cross-sell, no option choice). Animations need a clock that runs.

## How does a converted shop page list and answer?
- As the classic page (#24379), in cases the widget has its own way for: [[converted-shop-answers]], with the trials the last measurement takes over.

Related: docs/memory/designer/converted-shop-answers.md, docs/memory/designer/layout-type-converter-catalog.md, docs/memory/designer/layout-type-converter-catalog-detail.md
