---
name: search-results-one-page
description: Search Results widget in a large shop: price and address are read for the drawn page only, how a found product is told apart without its address, what a promoted product address does
module: widgets
---

## What does the widget read for a match it does not draw?
- Its title, kind, picture name, id and base price, which the search itself returns. The address and the price shown are read after the page is cut, for its rows alone, by `_pg_sw_search_catalog_details()` (#19701). Before, every match cost a query: 50,000 matches were 50,042 queries.
- The count, the three values of "Order of results", "Skip the first results" and what the visitor may see are settled before the cut and need neither: no order reads a price.
- The Preview's case "Long" is the one exception: it orders by all the text a row shows, so every row is filled first.

## How many queries does a page take?
- One for the address names of its products, one for those of its groups, one for all products of the groups' price ranges, one a level of groups below them, one for the prices fixed in the visitor's market.
- `_pg_sw_search_groups_read()` reads the groups together and hands them to `get_price_range()` as its third parameter; without it that function reads each group's own rows. The classic catalog and search pages hand it over too (`commerce/catalog-pages-query-count.md`).

## How is a found product told apart without its address?
- By its kind and id: `pg_search_result_key()` reads the row's `item_id`. Pages, records and files keep their address (`pg_search_result_address()`). Two items with one address name are two results.
- `_pg_sw_search_address_items()` looks the promoted addresses up together, by address name, and those items leave the list below the promoted line.
- A row of `_pg_sw_search_collect()` has an empty `url` and `price` for a catalog item until it is filled; a new reader of that list fills its rows the same way.

## What does it cost now?
- Sandbox, PHP 8.3, 20 a page, the first or the last page: 50,000 matches 2.4 s and 43 queries (8.8 s before), 2,500 matches of 50,000 products 1.3 s and 43 queries (1.6 s and 2,542 before). What is left is the search itself (`catalog-search-large-shop.md`).

## Test?
- `tests/search_results_one_page_test.php` draws the widget over a shop held in arrays and compares each row with the same item read alone, for a guest, a buyer with agreed prices and a market in euro.

Related: docs/memory/designer/search-results-order.md, docs/memory/designer/search-synonyms-promoted.md, docs/memory/data/catalog-search-large-shop.md
