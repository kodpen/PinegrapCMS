---
name: search-page-group-one-rule
description: A search page set to a variant set or to a missing group: what its search finds, what Edit Page keeps of the stored group, and how a new variant set's keywords reach the tag cloud
module: content, seo, tag_cloud_products
---

## What does a page's product group cover?
- `pg_product_group_covers()` (`includes/fn/content.php`) answers it: the browse groups reached from the group through browse groups, and the variant sets listed there; a set covers itself; 0 is the whole shop. It is pure: the caller gives the rows that count.
- Who asks it: the shop's search (`get_catalog_search_results()`: Search Results page and widget, the search of a classic Catalog page) with the groups switched on and on sale; the tag cloud (`pg_tag_cloud_groups()`) with all groups. The Site API and the assistants have no search that takes a page's group.
- A new reader calls it too, never a walk of its own.

## What does the search find on a page set to a variant set?
- The set, by its own words and by those of its variants, once: a variant is chosen on the set's page, as on every other search page. Before (#21655) it found only a variant that also stood in some browse group, and linked to that variant alone.
- What a visitor may see is asked after the rule: a set switched off, in the bin or with every variant off sale, and one listed by closed pages alone, is not found (`pg_catalog_open_search_ids()`).

## What does Edit Page do with a stored group its list does not offer?
- `pg_page_form_group_field()` (`includes/forms/page_form.php`) draws the product group of all five page kinds that have one (search results, catalog, order form, express order, shopping cart). It keeps the stored group chosen and says under the field why it is not offered: gone, holds variants, or under none of the groups in the list.
- A save that does not touch the field changes nothing. Before (#21656) the empty choice was selected, and any save stored "all product groups", or none.
- Only the lists of search results and catalog leave variant sets out.

## How do a new variant set's keywords reach the tag cloud?
- `pg_catalog_variant_set_create()` calls `pg_tag_cloud_follow_set()` (`includes/fn/tag_cloud_products.php`), which writes the set's own rows and builds no page. Before (#21657) they came with the next save of a product group.
- 1,000 sets in a shop of 20,000 products: 7.6 s before, 9.0 s after (sandbox, MariaDB 10.11, 2026-12-26).

Tests: `tests/search_page_group_test.php`, `tests/tag_cloud_follows_group_test.php`.

Related: docs/memory/commerce/search-page-cloud-follows-group.md, docs/memory/ui/stored-choice-kept.md, docs/memory/designer/search-results-one-page.md
