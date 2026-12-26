---
name: product-set-shown-whole
description: A product set (bundle) shown by what it holds: the design templates' product pages, a return's parts and those the buyer kept, minimum stock ordering the parts, never the set (#21217)
module: bundles, returns_stock, returns_stock_form
---

## Where do the design templates list what a set holds?
- The starter product page (`_pg_st_product_bundle()` in `fn/widgets_starters.php`, twin in `_buildStarterTree`, `style_designer.src.js`) draws "Contents of the bundle" with quantity and linked name, shown by `is_bundle`. All 36 design templates with a product page open with that starter, so each got it.
- A plain product's page is as before. A site that installed a template earlier keeps its page; the list is in the palette.
- Before, the list existed in the widgets and no template drew it: a visitor saw a set's name and price alone.
- Cost: one query more on a set's page, none per part (3 parts and 40 parts both 130) (confirmed 2, 2026-12-26: 5 and 40 parts alike).
- A part switched off is listed by name and quantity alone: [[product-set-part-off-listed]].

## What does a return's screen say of a set?
- The contents as sold (`order_item_components`), under the line's name at every status, never today's contents of the set (`pg_return_stock_contents_text()`).
- In "Goods in Stock" each part has two boxes: units fit for sale (`part_<line>_<product>`) and "Kept by the buyer" (`kept_<line>_<product>`). Kept units go into no stock, neither for sale nor to a location closed to sale; the two together may not pass the units of the return.
- The suggested refund does not change with a kept part: no rule prices a part. Staff type the amount.

## Where is a kept part stored?
- Nowhere of its own. It is worked out from the stock moves (`pg_return_stock_kept()`): with the unfit ones at a location, what is missing was kept; with "nowhere", kept and thrown away read as one ("in no stock: kept by the buyer or thrown away").
- The audit trail holds what was said, on a site without stock locations too.
- So the reports count a kept part as lost on unfit goods when the unfit ones went nowhere. A column would be needed to tell the two apart.

## How does a set's minimum stock work?
- A set at minimum M with N of a part needs M × N of the part. A part's need is the larger of its own minimum and the largest need of the sets that hold it, never the sum: all of them read the same units (`pg_product_stock_need()`, SQL twin `erp_stock_need_sql()`).
- A set is never low and gets no purchase line: picking it on Minimum stock orders its short parts, each once, or all its parts when none is short (`erp_stock_minimum_order_ids()`).
- A part switched off is still sold in a set, so the set's need holds it; its own minimum does not. Only sets on sale and out of the Recycle Bin ask.
- Before, a set and its part were each ordered to their own minimum: goods bought twice, and a purchase line for a set that has no stock.
- A shop with no minimum on a set keeps the plain queries (`pg_product_stock_set_minimums_used()`).
- Stock Planning's quantities go by sales speed, a set's sales counted on its parts; it lists no set.

Tests: `tests/design_template_bundle_contents_test.php`, `tests/returns_stock_kept_parts_test.php`, `tests/erp_stock_minimum_sets_test.php`.

Related: [[product-bundles]], [[product-bundles-storefront]], [[low-stock-one-answer]], [[order-returns-goods-into-stock]], [[cart-tax-estimate]]
