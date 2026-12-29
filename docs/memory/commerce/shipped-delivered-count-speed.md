---
name: shipped-delivered-count-speed
description: How the list count and the late figures of Shipped, Delivered and Shipping Status Shipped are read as a set over most of the shop, when they are not, the count_where hook of a list source, the figures
module: order_list_figures, order_list_late_counts, list_table
---

## Why was the count under Shipped and Delivered slow over all years?
- Whether an order is shipped is worked out from its lines and parcels, and the count asked that of every order, one at a time: 1.15 s of the 1.2 s a first batch took with 120,000 orders (#23248).

## How is it read now?
- `pg_order_list_state_set_sql()`: the parcels are added up by address once, the lines walked once beside them. An order whose addresses each have a parcel that left, all delivered or one still under way, and no quantity typed, is settled by that walk; the others are asked the full rule (`pg_order_list_quick_sql('state', …)`). The arithmetic of the rule is not copied.
- The list's count: `pg_order_list_count_where()` puts the set in the place of the condition. The rows are still read by the condition, order by order, which gives a batch at once.
- The late figures (`orders-over-years-late-figures.md`): the set is joined to the orders, and no order in it is asked its state again.

## When is the old form kept?
- For the count: when the other conditions (period, Status, Type, advanced filters) keep half of the shop's orders or fewer; the set costs the same whatever they keep. With Type Online, 0.11 s one at a time against 0.58 s. A cheap count without the state decides (0.04 s).
- For the figures: a period of half the shop or less, an advanced filter, one product, or the card data filter (`pg_order_list_from_lines_asked()`).
- With a search, and where the parcels' status is not a column yet.

## What is `count_where` of a list source?
- `pg_list_table_source()` takes it beside `next_where`: a callable (`where`, source) that writes the same condition for a count, with the same params. Not asked for a search, nor read by a source with `joins` or `branches`.

## How long does it take?
- 120,000 orders, 240,000 lines, 119,000 parcels, MariaDB 10.11, all years. Count: Shipped 1.15 s, now 0.62; Delivered 1.14, now 0.64; Shipping Status Shipped 1.14, now 0.64. First batch with its count: 1.2 s, now 0.7. Figures: 1.60 s, now 0.65 and 0.74.
- To ship gains nothing from its set in the count (0.34 against 0.32 s) and keeps its form. Not measured on MySQL.

## What must a change to it keep?
- The `LIMIT 9223372036854775807` of the derived tables: without it MariaDB reads the inner table again for each order and the query runs for minutes.
- `test_order_list_state_as_a_set_is_the_same_rule` and `test_order_list_figures_from_the_set_are_the_same` compare both forms over 600 seeded orders. SQLite's parser is too short for the set inside another query, so they read the set first and write its ids in its place.
- Under half a second needs a stored mark on the order, a schema change; none is planned.

Related: docs/memory/commerce/orders-over-years-late-figures.md, docs/memory/commerce/to-ship-count-speed.md, docs/memory/commerce/orders-paged-list.md
