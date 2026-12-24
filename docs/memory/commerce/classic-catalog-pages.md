---
name: classic-catalog-pages
description: How the classic Catalog page (get_catalog.php) shows a group with thousands of products: 120 a page with links; order, address, title and canonical of a later page (#19914)
---

## How does a classic Catalog page show a group with thousands of products?
- In pages of 120 items (`PG_CATALOG_BROWSE_PER_PAGE`), product groups and products counted together. 120 fills whole rows of 2, 3, 4, 5, 6 and 8 columns. A group with 120 items or fewer has no page links and looks as before.
- Every item stays reachable: the pages are linked under the items with plain links. It is not a cut like the search's best 100 ([[classic-catalog-search-limit]]).
- Symptom before: every product was read, sorted and printed at once; 50,000 products were a page of 53 MB and an error 500 at a `memory_limit` of 128M (#19914).

Related: docs/memory/commerce/classic-catalog-search-limit.md, docs/memory/data/catalog-search-large-shop.md, docs/memory/designer/widget-list-paging-catalog-search.md
