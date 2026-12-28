---
name: classic-product-page-no-shop-page
description: Classic product page (Catalog Detail page type) that no Catalog page names, or whose group's own attribute list leaves out an attribute: allowed, no warning in the error log, no search box (#22810)
module: classic_catalog
---

## A Catalog Detail page that no Catalog page names as its detail page: what does it show?
- The product as anywhere else; its keywords are words, not links, and the list of categories is empty. Both lead to the Catalog page, and there is none.
- No search box, in a site's own layout file too. The box would post to the product page itself in a field without a page id (`_query`), which nobody reads: the visitor searched and saw the same product again. The Catalog Item Detail widget leaves its search form out in the same case (`_civ_catalog_page()`).
- `pg_catalog_detail_shop_page()` (`includes/fn/classic_catalog.php`) gives the Catalog page's `id`, `name` and `product_group_id`, or the same three keys empty, so a layout file that prints `$catalog_page['id']` warns nowhere. `pg_catalog_detail_without_search()` takes the form out of the drawn layout; words a layout writes outside the form stay.

## The products carry an attribute that is not in the group's own list: what then?
- It is shown after the listed ones and nothing is picked for it, unless it has one option only. `pg_catalog_group_attribute()` answers the place and the Default Option of an attribute, listed or not, for both layouts. The widget does the same in `_civ_variant_attr_order()`.

## What was the symptom?
- One PHP warning a view in the first case, two more for each unlisted attribute in the second. The log of a busy shop filled with them and hid others.

Tests: `tests/classic_product_page_no_shop_page_test.php`.

Related: docs/memory/commerce/classic-product-page-set.md, docs/memory/commerce/product-attribute-kinds-classic-page.md, docs/memory/designer/layout-type-converter-catalog-detail.md
