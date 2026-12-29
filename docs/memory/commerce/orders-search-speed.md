---
name: orders-search-speed
description: What the search of Commerce > Orders costs over all years, and why the products, parcels, contacts and users are read table by table over a long period and order by order over a short one
module: order_page_list
---

## Why was a word over all years slow?
- With few hits every order is read. A column that is a subquery, or stands in a joined table, was looked up for each order, and `pg_list_search_where()` writes a column twice (as typed, and with I, İ, ı and i as one letter): 3 to 4 s with 120,000 orders (#23247).

## How is it read now?
- Period with more than half of the shop's orders (`pg_order_list_from_lines()`): `pg_order_page_list_search_tables()` finds the matching contacts, users, lines and parcels first, each table read once, then their orders.
- Shorter period: `pg_order_page_list_search_looked_up()`, order by order as before. The tables' reading costs the same whatever the period: a month took 0.25 to 0.7 s with it instead of 0.06.
- Which one is asked with the first word (`'can'`), so an opening without a search counts nothing.
- Both must find the very same orders: a cell changed in one is changed in the other. `tests/orders_search_speed_test.php` compares them.

## What does it cost (120,000 orders, 240,000 lines, MariaDB 10.11)?

| Word, all years | Before | After |
|---|---|---|
| Smith | 2.3 s | 0.6 s |
| buyer5000, no row | 1.4 s | 0.5 s |
| MI000003, 2 rows | 3.1 s | 0.7 s |
| ışık, 9,811 rows | 4.6 s | 1.4 s |
| Ali, 3,995 rows | 2.4 s | 1.2 s |
| YILDIZ, 10,666 rows | 2.8 s | 1.1 s |
| a / e, every row | 0.8 / 0.8 s | 1.0 / 1.5 s |

- 86 words over all years: 171 s before, 93 s after; over a month 5.0 and 4.7 s. Rows, first page and total the same for each.
- A word nearly every order holds is slower than before: the tables are read whole, while the order's own first cells had answered.

## What makes the server look up order by order again?
- A condition written before the word: `NOT EXISTS (an earlier line)` ahead of the LIKE is asked for every line, 0.69 s instead of 0.06. The column's `'and'` stands after it.
- `products JOIN order_items` straight inside an `IN (…)` that is ORed with others becomes a dependent subquery, 0.95 s; in a derived table with GROUP BY it is read once, 0.02 s.

## When is the date left out?
- Working it out is the dearest of the order's own cells (0.23 s). `pg_order_page_list_date_can_hold()` answers false for a word with more letters or digits in a row than a date has.

Related: docs/memory/commerce/orders-paged-list.md, docs/memory/commerce/fifty-thousand-orders-hunt.md, docs/memory/ui/list-search-column-keys.md
