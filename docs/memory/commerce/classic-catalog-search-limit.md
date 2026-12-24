---
name: classic-catalog-search-limit
description: How many matches the classic Catalog page with Search on (get_catalog.php) prints: the best 100, the total found and a sentence that says so, in the system and in a custom layout (#19702)
module: classic_catalog
---

## How many products does a search on the classic catalog page print?
- The best 100 in the search's own order, as the classic Search Results page does. Both ask `pg_catalog_search_best()` (`includes/fn/classic_catalog.php`, the number is `PG_CATALOG_SEARCH_BEST`) and print the sentence of `pg_catalog_search_best_text()`.
- "Found 12,345 items" names the total found; "Showing 100 of the most relevant results for: …" follows it only when some were left out.
- The cut comes after the search has left out what a visitor may not see and after the order is set, and before address, price range, picture and reference price are read, so these are read for 100 items only.
- Symptom before: every match on one page, 53 MB for 50,000 products (#19702).

## What does a custom layout get?
- `$items` holds the 100, `$number_of_items` the total found. The sentence is printed above the layout, not by it, so a layout file written before the limit shows it too and needs no change.

## Does browsing a product group have the limit?
- No: a cut there would hide products. A large group is shown in pages, every product reachable ([[classic-catalog-pages]]).

## Who must keep all matches?
- Nobody reads this page's search: the page's RSS feed and its ItemList data are off while it searches, and the search index renders it without a term. The Search Results widget calls `get_catalog_search_results()` itself, uncut, and pages its rows.

Related: docs/memory/designer/site-search-classic-limit.md, docs/memory/data/catalog-search-large-shop.md
