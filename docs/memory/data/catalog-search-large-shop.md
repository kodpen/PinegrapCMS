---
name: catalog-search-large-shop
description: Site search and catalog search in a shop with tens of thousands of products: how get_catalog_search_results() asks by id, and what the rest of the time is (#19672)
module: content
---

## Why did a search take over a minute in a large shop?
- `get_catalog_search_results()` (`includes/fn/content.php`) asked `in_array()` for every matched row, in the list of what can appear and in the list of what was added, so the time grew with the square of the matches (#19672).
- `get_catalog_search_results_for_condition()` now asks by `isset()` on lists keyed by id, which it builds itself. The lists it takes and gives back stay plain lists of ids, because every field's search and the translated search hand them on.
- `get_catalog_items_that_can_appear_in_search_results()` sorts the groups and the product links by their parent once, then walks the tree; it read every row again for each browse group before.

## What must stay as it is?
- The order of the results: the translated matches, then field by field (keywords, exact name, name, descriptions, details, meta keywords), each field sorted by `pg_catalog_browse_sort()`. A product in several groups is listed once, a select group stands for its products.

## What does a search cost now?
- Sandbox, PHP 8.3, one browse group, every product a match in its Full Description: `get_catalog_search_results()` 10,000 matches 0.3 s, 50,000 matches 1.7 s, 17 queries in both. Before: 2.9 s and 63 s.
- The search holds of each match only what orders it (id, name, short description, type). `pg_catalog_search_item_details()` reads picture, price, selection type and stock by id; the classic pages ask `get_catalog_search_results()` with `$details` false and read them for the 100 they print (#19914).
- Memory of the search itself with 50,000 matches: 46 MB at the peak, 88 MB before #19914.
- What is left is about a third each: one field's 50,000 rows read and put in items, their sort by name, and the fields searched after it, which read the same rows again to skip them. Less would need a limit in SQL, which changes the count shown: a decision, not a repair.

## What was left?
- The Search Results widget reads price and address for the drawn page only (`designer/search-results-one-page.md`).
- The classic catalog page prints the best 100 matches (`commerce/classic-catalog-search-limit.md`).

## Test?
- `tests/catalog_search_large_shop_test.php`: order, each item once, the rank of a translated search, 30,000 matches and 1,500 nested groups inside a time only a linear search keeps.

Related: docs/memory/data/catalog-search-turkish-i.md, docs/memory/designer/site-search-classic-limit.md
