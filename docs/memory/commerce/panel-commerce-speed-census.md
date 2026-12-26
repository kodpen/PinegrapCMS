---
name: panel-commerce-speed-census
description: Speed census of the panel's commerce lists and editors (measured again 2026-12-26): queries and time with 1 row and 40 or more, what still grows with the rows and in which function
---

## How was it measured?
- Sandbox, MariaDB, ERP on, 5 stock locations (one closed), 1 row and then 45 of each kind: 45 waves (11 not closed), returns, refunds, bundles, parcels, an order of 40 lines and one of 10 recipients. The frame alone is about 40 queries.

## Which screens still cost more with more rows?

| Screen | Queries, 1 row → many | What repeats |
|---|---|---|
| View Order, 10 recipients | 223→831 | `pg_order_ship_mark_read()` reads the whole order's units again for each recipient, 55 times and more |
| View Order, 40 lines | 221→312 | the same, and the answers and fields of each product form |
| Pick waves, all ticked | 85→305 | about 19 a wave: `pg_pick_wave_status_sync()` works each status out under its lock |
| Print order, 40 lines | 43→67 | the answers of each form piece |
| Packing slip, 40 lines | 37→83 | the fields of each line with a form, the answers of each piece |

## What was cured?
- Create Order, 35 lines: 98→65 with the cart read, 80→47 on a changed quantity, the product search 42→34. `local_sale_products_stock()` reads the stock of all rows at once (`pg_stock_quantities_at()`, `pg_bundles_quantity_at()`).
- Print order 183→67 (10 recipients 200→84), View Order 40 lines 428→312: `pg_order_view_lines_read()` reads the bundles' components and the number of gift cards and forms once an order.
- Packing slip 138→83: `pg_order_view_line_pieces()`, and `pg_product_form_line_read()` once a line instead of once a piece.
- Pick waves 305→62, Pick wave 150→106, Print pick list 125→81: an Open wave with nothing ticked is passed over when units were refunded, for its status can only be Open again (`pg_pick_wave_status_may_move()`).
- No query a row any more: Orders 82, Pack 64, Pack with a box open 91, Catalog Manager 28, Shipping methods 49, Supplier feeds 44, Featured & New Items 44, Offers 53, Verified addresses 50, Products 65, Edit Product 126.
- `pg_stock_locations()` keeps its rows for a short while in a request; the units returned of a list of orders are read once.

## What must stay a fresh read?
- `local_sale_stock_error()`, which decides whether a line is taken, reads the stock at the moment it is asked, never the list's figures.
- A ticked wave's status is worked out under the wave's lock.

## Is an index missing?
- None was met: `form_data`, `order_item_gift_cards` and `order_item_components` have one on `order_item_id`.

## What was not measured?
- Edit Product Group with many attributes (88 queries without any).
