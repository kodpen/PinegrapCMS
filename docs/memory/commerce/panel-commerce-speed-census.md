---
name: panel-commerce-speed-census
description: Speed census of the panel's commerce lists and editors (2026-12-25): queries, CPU, time with 1 row and 40 or more, what grows with the rows, in which function, the cut and its size
---

## How was it measured?
- Sandbox, MariaDB 10.11, opcache, ERP on, 5 stock locations; two databases, 1 row and 45 of each kind (600 orders, 47 returns). The Performance Log shows 5 queries more. The frame alone is 40.

## Which screens cost too much?
Queries, CPU ms and time ms are 1 row → 40 or more. "After" is an estimate; (m) was tried.

| Screen | Queries | CPU | Time | Excess | After |
|---|---|---|---|---|---|
| View Order, 10 recipients | 193→604 | 18→46 | 45→136 | A, B | 230 |
| Pick wave, 45 orders | 93→371 | 14→25 | 35→85 | C, D | 90 |
| Offers | 51→350 | 11→28 | 20→60 | 6 an offer: `_pg_offer_load()` (`edit_offer_f.php`) from `pg_offer_list_entry()` | 56 |
| Print pick list | 72→350 | 9→22 | 26→81 | C, D | 70 |
| View Order, 40 lines | 193→335 | 19→28 | 45→73 | A | 220 |
| Pack, queue | 59→327 | 11→26 | 24→77 | D 178 (149 without, m), C | 57 |
| Create Order, a product added, 35 lines | 71→204 | 8→14 | 18→35 | D 3 a line (95 without, m), stock 1 a line: `local_sale_product_stock()` | 62 |
| Featured & New Items | 45→181 | 10→18 | 18→42 | 2 a group: `get_items_that_can_be_featured_and_new()` | 43 |
| Orders, 100 rows | 86→167 | 14→31 | 34→90 | C | 88 |
| Print order | 42→160 | 9→15 | 18→37 | A (`print_order.php:916`, `:1031`, `:1117`) | 43 |
| Catalog Manager, list | 28→151 | 5→10 | 10→33 | 2 a group: `pg_catalog_group_stats()`, `pg_catalog_direct_product_count()` | 30 |
| Edit Product | 140→138 | 23→25 | 44→51 | none a row; 80 in `pg_pb_render_product_screen()`, 12 read twice | 125 |
| Pick waves | 59→131 | 11→18 | 21→43 | C | 61 |
| Edit Product Group | 79→122 | 16→21 | 28→43 | 1 an attribute: `edit_product_group.php:317` | 83 |
| Verified addresses | 106→106 | 18→18 | 34→30 | a count a state: line 87 | 45 |
| Shipping methods | 46→97 | 10→20 | 19→34 | 1 a method: `pg_shipping_method_list_zones()` | 47 |
| Supplier feeds | 42→85 | 10→12 | 17→22 | 1 a feed: `pg_supplier_feed_last_run()` | 42 |
| Packing slip | 33→76 | 8→10 | 14→22 | 1 a line: `print_packing_slip.php:288` | 38 |

- A: 3 a line, `view_order.php:1652`, `:1718`, `:1750` (`pg_pick_pack_bundle_components()` takes a list, gets one).
- B: about 30 a recipient, 24 of them `pg_order_ship_mark_read()`, which reads the whole order's units twice each time.
- C: 2 an order with a return or refund, `pg_credit_points_lines_counted()` in the loop of `pg_orders_units_refunded()`; a wave asks three times. One read for all orders cuts five screens.
- D: `pg_stock_locations()` reads the same rows again for every line.

## Which have no query a row but pass 60?
- Unfinished orders 85, Pack with a box open 85, Create Product 78, View Return 78, Products 71. With 20,000 products Products takes 0.34 s of SQL: 14 filter counts over the whole table (`view_products.php:186`).

## Which are fine (39 to 62, none a row)?
- Returns, stock history, planning and minimums, attributes, zones, tax zones, commissions, gift cards, key codes, subscriptions, cart quotes, bookings, markets, currencies, the reports, the other lists, and their editors.

## What is asked of the architect?
- No missing index was met with 20,000 products and 50,000 key codes; orders stayed at 600.
- May `pg_db_keeping()` (#20835) hold View Order, Pack, waves and Create Order? Same text again: 189, 179, 213, 104.

## Which open PRs hold the files?
- `view_order.php` #20468 #20470 #20807 #20844 #20851 #20867 #20874; `pick_waves.php`, `pack.php`, prints #20468; `local_sale.php` #20468 #20874; C #20470 #20807; `edit_product_group.php` #20873; `product_builder.php` #20636 #20656 #20779 #20780.
