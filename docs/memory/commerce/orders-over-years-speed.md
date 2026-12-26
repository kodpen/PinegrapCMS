---
name: orders-over-years-speed
description: Speed of All Orders (view_orders.php) over a period of years on a shop with a million orders: one query for the figures, how it is read, the traps, what stays slow
module: order_list, order_list_figures
---

## Which reads made All Orders slow over a period of years?
- The rows were quick. The figures were not: orders and Total, refunded, the other currencies, the days of the sparklines, what the filters hide and the counts of the quick filters were a query each, all over the same orders, and the period before had its own (#21267).
- A quick filter or a filter on the lines was asked again by each of them; the page's `IN (SELECT DISTINCT …)` ran whole before the first row.

## How are they read now?
- One query a period, `pg_order_list_figures_sql()` (`includes/fn/order_list_figures.php`): inside, each order of the dates once with its facts (does it pass Status, does it pass Type, awaiting payment, proof, the state of its parcels, its day); outside, a count and the sums for each combination, a few hundred rows at most.
- `pg_order_list_figures()` adds those up in PHP into every figure of the screen. The period before is the same query with `$previous`, which asks only what the list's own filters need.
- Status and Type are columns there, not conditions, because the "hidden by the filters" line counts the orders they leave out. Costly facts are asked only of the orders both keep.
- The first page reads the ids of its orders, then the columns of those ids; with a count of zero no rows are asked.
- The two all-time figures of online orders (total, refund pending) are one reading.

## What is the light walk over an order's lines?
- `pg_order_list_settled_sql()` looks once at the lines and their parcels and settles most orders: every parcel delivered, or no line to an address. NULL means it cannot tell, and the full rules (`pg_order_list_quick_sql()`) are asked.
- It may never answer where the full rules would say something else. A new rule for the pills or the proofs needs a look at it; `tests/order_list_figures_test.php` compares both.

## Which trap is in the SQL?
- MariaDB turns a bare `EXISTS (… order_items …)` in a WHERE into a join over every line of the shop: 6.3 s for the rows of To ship over a year. Written `CASE WHEN EXISTS (…) THEN 1 ELSE 0 END = 1` it is asked one order at a time: 0.27 s (`pg_order_list_each_order_sql()`).
- The tests read this SQL with SQLite, whose parser overflows when it nests deeper.

## What does it save?
- 1.00 M orders, 1.72 M lines, MariaDB 10.11, the whole page without the menu's count, seconds. Six years: 40.2, now 16.8; Complete 28.8, now 13.3; a payment method 21.4, now 6.8; To ship now 17.8.
- One year: 10.4, now 4.6; To ship 39.0, now 7.0; Shipped 24.8, now 6.5; Delivered 25.7, now 7.0; Proof 16.3, now 6.4; Shipping Status Unshipped 35.4, now 8.9; a billing state 20.6, now 7.0; a product name 18.5, now 7.5.
- One month: 1.8, now 1.4; by delivered date 11.9, now 3.9. MySQL 8.0: `shop-prs-trial-mysql8-orders.md`.

## What stays slow, and why?
- The counts of the quick filters: the parcels' state of every order, about 13 s over six years; no index is missing. Over many orders they come after the page (`orders-over-years-late-counts.md`). So do the figures of a list of To ship, Shipped, Delivered or proofs, which need that walk (`orders-over-years-late-figures.md`).
- The search box is not part of this: `list_table_rows` reads the rows and then their number, each over every order of the dates: 6 to 9 s over a year, 51 s over six years.

## What must a change keep?
- The figures say what a query for each would say. `pg_order_list_quick_counts_sql()` and `pg_order_list_hidden_counts_sql()` (`order_list.php`) are kept as that measure for the tests; the screen no longer runs them.

Related: docs/memory/commerce/orders-over-years-late-counts.md, docs/memory/commerce/to-ship-count-speed.md, docs/memory/commerce/orders-paged-list.md, docs/memory/commerce/orders-list-hidden-by-filters.md
