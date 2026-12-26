---
name: panel-commerce-speed-census
description: Speed census of the panel's commerce lists and editors (measured again 2026-12-26): queries and time with 1 row and 40 or more, what still grows with the rows and in which function
---

## How was it measured?
- Sandbox, MariaDB, ERP on, 5 stock locations (one closed), 1 row and then 45 of each kind: 45 waves (11 not closed), returns, refunds, bundles, parcels, an order of 40 lines and one of 10 recipients. The frame alone is about 40 queries.

## Which screens still cost more with more rows?

| Screen | Queries with many rows | What repeats |
|---|---|---|
| View Order, 10 recipients | 442 | about ten reads a recipient (tracking numbers, returns, refund notes, marketplace match), and the answers and fields of each product form |
| View Order, 40 lines | 301 | the answers and fields of each product form |
| Pick waves, all ticked | 339 | about 19 a wave: `pg_pick_wave_status_sync()` works each status out under its lock |
| Print order, 40 lines | 67 | the answers of each form piece |
| Packing slip, 40 lines | 98 | the answers of each piece and part |

## What was cured?
- Create Order, 35 lines: 99→66 with the cart read, 82→48 on a changed quantity, the product search 43→35. `local_sale_products_stock()` reads the stock of all rows at once (`pg_stock_quantities_at()`, `pg_bundles_quantity_at()`).
- Print order 144→67 (10 recipients 161→84), View Order 40 lines 378→301: `pg_order_view_lines_read()` reads the bundles' components and the gift cards once an order; the answered pieces come from `pg_order_form_parts()`.
- Packing slip 122→98: `pg_product_form_line_read()` once a line instead of once a piece; the count of answered pieces is the line's own, a part's form is drawn apart.
- Pick waves 339→63, Pick wave 160→110, Print pick list 135→85: an Open wave with nothing ticked is passed over when units were refunded, for its status can only be Open again (`pg_pick_wave_status_may_move()`).
- No query a row any more: Orders 82, Pack 64, Pack with a box open 93, Catalog Manager 28, Shipping methods 49, Supplier feeds 44, Featured & New Items 44, Offers 53, Verified addresses 50, Products 65, Edit Product 129.
- `pg_stock_locations()` keeps its rows for a short while in a request; the units returned of a list of orders are read once.

## What must stay a fresh read?
- `local_sale_stock_error()`, which decides whether a line is taken, reads the stock at the moment it is asked, never the list's figures.
- A ticked wave's status is worked out under the wave's lock.

## Is an index missing?
- None was met: `form_data`, `order_item_gift_cards` and `order_item_components` have one on `order_item_id`.

## What was not measured?
- Edit Product Group with many attributes (88 queries without any).
