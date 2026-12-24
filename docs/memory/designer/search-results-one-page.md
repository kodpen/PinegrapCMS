---
name: search-results-one-page
description: Search Results widget in a large shop: price and address are read for the drawn page only, how a found product is told apart without its address, what a promoted product address does
module: widgets
---

## What does the widget read for a match it does not draw?
- Its title, kind, picture name and id, which the search itself returns. Price and address are read after the page is cut, for the rows of that page alone (#19701). Before, every match cost a query: 50,000 matches were 50,025 queries and 5.4 seconds.
- The count, the three values of "Order of results", "Skip the first results" and what the visitor may see are settled before the cut and need neither: no order reads a price.

## How is a found product told apart without its address?
- By its kind and id, the row's `key`. Pages, records and files keep their address (`pg_search_result_address()`).
- A promoted address that is a product or a product group is looked up once, by address name, and the item leaves the list below the promoted line.

Related: docs/memory/designer/search-results-order.md, docs/memory/designer/search-synonyms-promoted.md, docs/memory/data/catalog-search-large-shop.md
