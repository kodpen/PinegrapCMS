---
name: search-results-order
description: The Search Results widget's "Order" setting (result_order): products first, pages first or by relevance; how a title matches in any language, which templates start with pages first
---

## What does "Order" do?
- A setting of the Search Results widget under "Search only in": cfg `result_order`, read by `pg_search_order_setting()` (`includes/fn/site_search_order.php`). `products` (products first) is the default and what a missing or unknown value means, so a site made before the setting lists as it did; `pages` puts the pages before the products; `relevance` mixes them.
- Featured results (Search Keywords, promoted results) stay on top in all three: the site's owner put them there.
- Owner (2026-12-24): the three values, products first as the default, the Support Center of the shipped templates with pages first; an installed site changes only when its owner changes the setting. Why: on a new shop the word for "return" listed 20 products, whose Details text names returns, before the Shipping and Returns page (#19638).

## What is "by relevance"?
- Rank 1: the title holds the whole query. Rank 2: it holds every word of it, in any order. Rank 3: the rest, found by its text or by a synonym. Within a rank today's order stays (products, then pages, each list in its own order).
- `pg_search_order_rows()` is pure and reads only the titles of the rows the search found. The count, the pages, "Skip the first results" and the click script read the ordered rows.

## Which screens are not changed?
- The classic Search Results page (`get_search_results.php`), the header's product search and `article_suggest.php`: they do not read the setting.
