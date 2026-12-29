---
name: orders-search-speed
description: What the search box of Commerce > Orders costs over all years, and why the products, parcels, contacts and users are looked for in their own tables first
module: order_page_list
---

## Why was a word over all years slow?
- With few hits every order is read. A column that is a subquery, or stands in a joined table, was looked up for each order, and `pg_list_search_where()` writes a column twice (as typed, and with I, İ, ı and i as one letter): 3 to 4 s with 120,000 orders (#23247).

Related: docs/memory/commerce/orders-paged-list.md, docs/memory/commerce/fifty-thousand-orders-hunt.md
