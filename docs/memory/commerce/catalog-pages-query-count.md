---
name: catalog-pages-query-count
description: Queries, CPU and time of the Catalog, product and Search Results pages with 1, 45 and 2,000 groups; what a list, the group menu and the simple search read together, and what still grows
module: ecommerce, classic_catalog, widgets, widgets_catalog, catalog_reach
---

## What did a group or a product cost before?
- One catalog page asked the database for each row: the group menu three times a group (its row, its children, its address), a list once a row for the address and twice a group for the price range, Search Type "simple" three times a searchable page. A shop of 2,000 groups made 10,175 queries for one page (#21035).

## What is read together now?
- The group menu: `get_product_groups()` reads a level of groups at a time, `address` adds the address names. Enabling or disabling a group and the list of products it takes off sale walk with it too.
- A list: `pg_catalog_items_read()` (`classic_catalog.php`) reads the address names and, through `_pg_sw_search_groups_read()`, what `get_price_range()` asks for, and the products' fixed prices, tax note and content (`pg_market_prices_read()`). A new list on a classic page uses it; `get_catalog_item_address_name_from_id()` is for one item.
- The designed Catalog's group tree: `_pg_catalog_group_tree_read()`, a query a level, seven at most. `pg_catalog_closed_below()` leaves out in PHP what `pg_catalog_open_below_sql()` leaves out of a list.
- Search Type "simple": `pg_search_simple_matches()` (`get_search_results.php`) reads page regions of 100 pages and designs of 25 pages at a time; `pg_search_page_collections()` serves the designed search as well. 46 designs of 180 KB took 4 MB more memory than one by one.
- Ids go in lists of 1,000.

## What do the pages cost?
- Sandbox, 2026-12-25, PHP 8.3 with OPcache, signed out, median of 5, before → after:

| Page | Rows | Queries | CPU ms | Time ms |
|---|---|---|---|---|
| Catalog, classic layout | 1 group | 141 → 138 | 12 → 11 | 26 → 25 |
| | 45 groups | 377 → 142 | 19 → 12 | 43 → 25 |
| | 45 products | 187 → 142 | 14 → 14 | 31 → 30 |
| | 2,000 groups | 10,175 → 143 | 231 → 38 | 802 → 78 |
| Catalog, system layout | 45 groups | 267 → 144 | 25 → 22 | 54 → 46 |
| | 45 products | 201 → 149 | 20 → 18 | 47 → 44 |
| Catalog, designed | 45 groups | 185 → 143 | 24 → 27 | 50 → 47 |
| | 2,000 groups | 2,140 → 143 | 84 → 39 | 362 → 79 |
| Product, classic layout | 45 groups | 277 → 162 | 16 → 14 | 38 → 33 |
| Product, designed | 45 groups | 229 → 187 | 28 → 28 | 56 → 49 |
| Search, classic layout | 90 found | 271 → 163 | 35 → 32 | 94 → 87 |
| Search, system layout | 90 found | 373 → 166 | 38 → 34 | 102 → 90 |
| the same, "simple", 46 more pages | 90 found | 509 → 172 | 43 → 34 | 116 → 88 |

- A signed-in customer adds about 60 queries to each. Peak memory stays within 0.1 MB; with 2,000 groups it is up to 2.2 MB more.

## Which order do two alike groups stand in?
- Sort order, then name, then id. Before, two groups of one parent with the same sort order and the same name stood as the database server happened to return them.

## What still grows with the rows?
- A page in a second language: one query for each address on it, `pg_tr_path_is_file()` (`includes/translate/render.php`) asking whether it is a file. 45 groups: 224 queries, 2,000 groups: 2,181.

Tests: `tests/catalog_pages_read_once_test.php`.

Related: docs/memory/designer/search-results-one-page.md, docs/memory/commerce/classic-catalog-search-limit.md, docs/memory/commerce/order-pages-query-count.md
