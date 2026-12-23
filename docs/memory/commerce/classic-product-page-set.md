---
name: classic-product-page-set
description: Classic product page of a group, products told apart by SKU; a variant set with every variant off sale answers 410 and is in no shop list, Catalog widget, search or sitemap
module: classic_catalog, widgets_catalog
---

## Two products of a group show the same name and price: what does the drop-down say?
- Each of them gets its Product ID / SKU in front, "SP1 - Plan ($79.95)", as `pg_product_pair_name()` writes a product elsewhere. A line that is already unique stays as it was, so a price or an out-of-stock message that differs is enough.
- Products that share the SKU too (the column is not unique) get "#" and the product's id at the end. No product is ever left out.
- `pg_catalog_distinct_labels()` (`includes/fn/classic_catalog.php`, pure) does it for the classic product page (system and custom layout, drop-down, mobile radio buttons and the plain list) and for the drop-down layout of the order form, classic and designed (`get_order_form.php`, `widgets_order_form.php`).
- Why: a drop-down's options are an array with the shown text as its key, so the later product took the place of the earlier one, and the one in stock could be the missing one (#18595).
- The variant pickers (attributes) are not touched: `init_product_attributes()` in `frontend.src.js` fills them by option id.

## What does a variant set answer when all its variants are off sale?
- On the classic product page and the classic shop page: 410, "This product is not on sale at the moment." and the link to the shop, as for a product off sale (#18633). It was 200 with the set's name and nothing to buy. `pg_catalog_set_off_sale()` asks it; a set without any product counts too.
- Only a group with Display Type select: an empty browse group is still a page. On the shop page a set that holds child groups on sale is still opened, and a set the page is itself set to show (no group in the address) is not asked, as the link would lead back to the same page.
- The shop page's lists (browse, featured, new) and `sitemap.xml` leave such a set out, for designed pages' sitemap entries too: `pg_catalog_set_on_sale_sql()`, `get_catalog_items_for_sitemap()`.
- A group switched off keeps the shop page's older sentence, "Sorry, the item is not currently available." (410).

## Does the shop search list a set with nothing on sale?
- No (#18682): the search of the shop page, the classic Search Results page and the Search Results widget share `get_catalog_search_results()` (`includes/fn/content.php`), which reads its groups with `pg_catalog_set_on_sale_sql()`. Before, the set was listed and its link answered 410.
- The groups are filtered before any text is compared, so a match in the translated texts does not bring the set back either. One variant on sale keeps it listed.
- A set inside a switched-off group was never listed: the search walks down from the page's group through groups that are on.

## Does the Catalog widget show a set with nothing on sale?
- No (#18741): its cards, browsing and searching, and its group tree read the child groups with one query, `pg_catalog_child_groups_sql()` (`includes/fn/widgets_catalog.php`), which asks `pg_catalog_set_on_sale_sql()`. Before, the set kept its card without a price and its link answered 404. A browse group keeps its card, empty or not.
- The Tag Cloud leaves the set's keywords out (#18742): `designer/tag-cloud-widget.md`.

Tests: `tests/classic_catalog_test.php`, `tests/catalog_search_set_off_sale_test.php`, `tests/variant_set_off_sale_lists_test.php`.

Related: docs/memory/commerce/mail-link-thing-gone.md, docs/memory/commerce/catalog-page-hunt.md, docs/memory/designer/order-form-widget.md
