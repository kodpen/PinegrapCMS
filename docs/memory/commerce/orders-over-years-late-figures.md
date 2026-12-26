---
name: orders-over-years-late-figures
description: To ship, Shipped, Delivered and proof lists over more than 50,000 orders draw rows first, total and export later; the two forms of the To ship query, page times
module: order_list_figures, order_list_late_counts, list_table
---

## Which lists draw their rows before their figures?
- More than 50,000 orders in the period (`pg_order_list_late_limit()`) and a quick filter that walks an order's lines: To ship, Shipped, Delivered, the proofs. The rows cost 0.14 s, the figures seconds.
- Total, Orders, the change on the period before, the sparklines and the "hidden by the filters" line come from `view_orders.php?figures=1&list_tab=…`, behind the same rights check and key of the filters as the counts (`orders-over-years-late-counts.md`).
- No rows found and no Status or Type chosen: the figures are 0 without a query.

## What does a list work without while its total is not there?
- The next rows come by a cursor, so scrolling, opening, picking rows and sorting work. The total is needed by three things only: the number beside the title, Select all (Ctrl+A) and the export. They wait: no number, no button, a disabled export.
- The next rows of To ship took 6 to 9 s (the EXISTS trap in `orders-over-years-speed.md`), now 0.14 s: the source's `next_where` (`pg_list_table_source()`) rewrites the condition for reading on from a cursor. `pg_order_list_paged_source()` adds it, and the driver's definition of the list names that function. Not a `page` of its own: that list narrows a selection itself.
- `data-pg-list-total=""` says "not counted"; 0 is a count. `pg_list_table.js` takes the number from the event `pg-list-table:counted`. A search or a sort before it counts by itself and keeps its own number.
- When the request fails the figures show a dash, Select all and the export stay off until the page is opened again.

## Which currency reading runs with a batch of rows?
- Whether every order is in the base currency (amounts written to Excel as numbers), once a request, in `pg_order_page_list_source()`: about 3 s over six years, 15 for Shipped. Asked of the currency before the lines it takes 2.6 s; not done yet.

## Which two forms does the To ship query have?
- Order by order: the rule stands in the WHERE and is asked of each order of the period. Fast while the period is a small part of the shop.
- From the lines: the lines the menu's count looks at give the orders once, then the same rule decides each. Its cost is the shop's, not the period's: 5 to 6 s at 1.72 M lines whatever the dates.
- `pg_order_list_from_lines()` takes the second when the period holds more than half of the shop's orders. The period before is always read order by order.
- Neither copies the rule's arithmetic: `pg_order_list_quick_sql('to_ship', …)` and `pg_units_to_send()` stay the only places.
- `test_order_list_to_ship_agrees_with_the_menu` holds the list, its next rows, both forms, the quick filter's number and the menu's count to the same orders: units left, one address sent of two, a pre-order not out.
- `test_order_list_to_ship_alone_says_what_the_whole_reading_says` compares both forms with the whole reading.

## How long do they take?
- Query, seconds, order by order / from the lines / the whole reading: 30 days 0.13 / 5.27 / 0.40, one year 2.18 / 5.60 / 3.45, three years 5.58 / 6.13 / 8.50, six years 10.1 / 6.14 / 16.4.
- Page in a browser, seconds, rows usable / figures there. To ship: one year 1.8 / 6.4 (whole 6.9), six years 1.7 / 7.1 (whole 16.7). Shipped: 1.8 / 8.2 and 1.8 / 22 to 34. Delivered: 2.0 / 8.4 to 10.9 and 2.0 / 34.
- 1.00 M orders, 1.72 M lines, MariaDB 10.11. Not on MySQL.

## What stays slow?
- An empty list of proofs: every order is looked at before the page can say there is none, 5 s over a year, 10 s over six.
- Shipped and Delivered have no second form: nearly every order is in them, so the whole walk is the answer.

Related: docs/memory/commerce/orders-over-years-late-counts.md, docs/memory/commerce/orders-over-years-speed.md, docs/memory/commerce/to-ship-count-speed.md, docs/memory/commerce/orders-paged-list.md
