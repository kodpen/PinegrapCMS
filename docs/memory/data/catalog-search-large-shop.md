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
