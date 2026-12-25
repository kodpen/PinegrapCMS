---
name: tax-report-orders
description: The Tax Report (Commerce, tax_report.php): tax charged and given back over the orders by country, tax name and rate, for GST and QST returns; which orders, which day a refund stands on, CSV, speed
module: tax_report
---

## What does the Tax Report show?
- One row for each country, tax name and rate ("GST 5 %", "QST 9.975 %"): taxable amount, tax, tax refunded, tax left. Year, quarter or month; the CSV holds the same rows. For a shop that writes no ERP document; the ERP's own report counts documents and the One-Stop Shop Report is for EU member states.
- An order keeps no zone, so there is no zone column: the country is the one its lines keep, else the order's address.
- A line without named parts (a zone without names, an older order, a marketplace order) stands in the row of its rate with the site's word for tax. So the Tax column adds up to `orders.tax` of the period.
- An amount taxed under two names is in both rows and once in the total.

## Which orders does it count, and when?
- Completed and exported orders, by order day in the site's time zone, after the order discount, in base currency (`tax-oss-report.md`). A cancelled order is not counted; a line under the table says so.
- `UNIX_TIMESTAMP()` in SQL cuts a year in the server's zone, not the site's: a check by hand takes the bounds from PHP.

## Where does the tax inside shipping and surcharges stand?
In a column of its own, on top of `orders.tax` (those prices hold it), shown only when a charge holds tax. Tax left = Tax + that column - Tax refunded.

## In which period does a refund stand?
- On its own day (`order_refunds.created_at`), also when the order is from an earlier period: a filed return does not change afterwards. The Order Report does not take refunds off.
- A refund that belongs to a return takes the tax of the returned lines; one without lines takes the tax by money back / paid. The state before the period is worked out first, so no refund counts twice.

## How is it read?
- `includes/fn/tax_report.php`, loaded by the page alone: `pg_tax_report_read($from, $to)` then `pg_tax_report_rows()`; the screen, the CSV and any later API answer use these two. No other loop adds the names up.
- Orders go by 500 at a time, with `pg_orders_tax_parts()` (`tax_parts.php`) for the names; no query per order.
- Measured (2026-12-25; 50,000 orders, 150,000 lines, 2,500 refunds): a year 3.8 s, 506 queries, 95 MB peak; a month 0.3 s, 46 queries. `order_refunds.created_at` has no index: the scan took 0.6 ms.

Related: docs/memory/commerce/tax-named-parts.md, docs/memory/commerce/tax-named-parts-doors.md, docs/memory/commerce/tax-oss-report.md
