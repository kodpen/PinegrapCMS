---
name: orders-over-years-indexes-measured
description: Two indexes and a stored "may be to ship" mark measured for the To ship list on a million orders and not taken; the figures and what each would cost
module: order_list_figures
---

## Would an index make the To ship list faster?
- Measured, not taken (2026-12-26). The indexes tried: `order_items (order_id, ship_to_id, quantity, shipped_quantity)` and `shipping_tracking_numbers (order_id, ship_to_id, source, delivered_at, status, number)`.
- The figures query, seconds, one year / six years: read order by order 2.3 / 10.5, with both indexes 1.6 / 6.7. Read from the lines without an index: 5.6 / 6.1, and the list takes that form over long periods (`orders-over-years-late-figures.md`).
- So they gain about 0.7 s on figures that come after the rows, and every write of a line or a parcel pays for them (not measured).

## Would a stored mark on the order?
- 0.9 / 1.4 s, the fastest, and a schema change. It has to be written wherever lines, shipped quantities, parcels, refunds or returns change (SQL that writes those tables stands in about 41 files), and an order that misses its mark drops out of To ship. Not taken.

1.00 M orders, 1.72 M lines, MariaDB 10.11; not measured on MySQL.

Related: docs/memory/commerce/orders-over-years-late-figures.md, docs/memory/commerce/orders-over-years-speed.md, docs/memory/commerce/to-ship-count-speed.md
