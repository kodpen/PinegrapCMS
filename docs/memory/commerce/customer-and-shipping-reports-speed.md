---
name: customer-and-shipping-reports-speed
description: Speed of the Customers Report, the Shipping Report and Returns on a shop with a million orders: which reads were heavy, how they are read, the figures on MySQL 8.4 and MariaDB, what stays slow
module: shipping_report
---

## Which reads made these screens slow? (PR #21049)
- Shipping Report: one query brought every order line of all time to PHP and asked the parcels, refunds and returns of each several times. The period does not narrow it: "Before", "After" and "Total" stand for every order.
- Customers Report, Value: the names of about 40 top customers looked up by `orders.order_number`, which has no index: every order read at each opening, in the CSV and in the API.
- Customers Report, Rhythm: the list counted through the joins that only bring names. MariaDB drops such joins, MySQL looks every row up. A list source now names `count_from`, the FROM it is counted in while nothing is searched.
- Returns ("Goods that came back"): nothing slow, 0.8 s with 24,802 returns.

## How is the Shipping Report read?
- `pg_shipping_report_sql()` groups by product, kept name (byte by byte) and column. A line of an order with no refund by lines and no refunded return has sent its shipped quantity, or all of it once a parcel left; only the other orders' lines ask the long expressions (`units-to-send.md`).
- "Any" asks no parcel: sent and still to send add up to the line. "Unshipped" picks the waiting lines first, in a derived table whose LIMIT keeps the server from merging it.
- The parcels are a set, `(order_id, ship_to_id) IN (SELECT ...)`: an `EXISTS` inside an OR took MySQL twice as long. The join order is written with `STRAIGHT_JOIN` between the tables; as a word after SELECT, MariaDB loses it when it merges the derived table.

## What are the figures?
- 1.00 M orders, 1.74 M lines, 394,000 customers, 128 MB buffer pool; seconds before and after (confirmed 1, 2026-12-25):

| Read | MariaDB 10.11 | MySQL 8.4 |
|---|---|---|
| Shipping, Unshipped | 14.0 → 5.2 | 15.9 → 3.9 |
| Shipping, Shipped | 43.2 → 14.0 | 39.5 → 12.6 |
| Shipping, Any | 35.9 → 12.1 | 42.4 → 11.7 |
| Customers, Value | 0.6 → 0.02 | 1.0 → 0.02 |
| Customers, Rhythm | 0.5 → 0.5 | 21 to 41 → 0.8 |

- "Shipped" and "Any" took 1.8 GB of PHP memory before, more than a usual `memory_limit`; the page now peaks at 24 to 63 MB with 14 days, 118 MB with 93.
- With 100 orders every screen takes 11 to 22 ms before and after.
- Addresses that wait for a moved pre-order ([[preorder-moved-day]], MariaDB, 300,000 orders, 600,000 lines, 2027-01-01): with 1,000 of them Unshipped 2.3 → 2.3 s, Any 3.1 → 3.8 s, a list by ship date 0.04 → 0.6 s; with 20,000 2.1 → 2.9, 3.4 → 6 and 1.6 s. Without a running pre-order the queries are the ones of before.

## What stays slow, and what was tried?
- "Shipped" and "Any" read every line, its order and its address. A covering index on `orders (id, status, order_date)` changed nothing: 5.1 and 4.0 s with and without it.
- The first panel page of a minute also pays for the main menu's To ship count: 4.6 to 5.0 s on MariaDB, 18 to 25 s on MySQL (`to-ship-count-speed.md`).
- The Rhythm CSV of 394,000 customers takes 18 to 23 s; a search in the Rhythm list still counts through the joins.

Tests: `tests/shipping_report_sum_test.php`, `tests/customer_values_test.php`, `tests/list_table_test.php`.

Related: docs/memory/commerce/shipping-report.md, docs/memory/commerce/customer-value-summary.md, docs/memory/commerce/customer-rhythm-report.md
