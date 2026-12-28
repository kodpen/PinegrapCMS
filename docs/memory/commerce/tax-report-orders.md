---
name: tax-report-orders
description: The Tax Report (Commerce, tax_report.php): tax charged and given back over the orders by country, tax name and rate, for GST and QST returns; which orders, which day a refund stands on, CSV, speed
module: tax_report
---

## What does the Tax Report show?
- One row for each country, tax name and rate ("GST 5 %", "QST 9.975 %"): taxable amount, tax, tax refunded, tax left. Year, quarter or month; the CSV holds the same rows. For a shop without ERP documents; the One-Stop Shop Report is for EU member states.
- An order keeps no zone, so there is no zone column: the country is the one its lines keep, else the order's address.
- A line without named parts (a zone without names, an older order, a marketplace order) stands in the row of its rate under today's tax name of the settings (`pg_store_tax_word()`); one line on the page and in the CSV says so (`unnamed`). A part without a name in an order with names is "Other tax". So the Tax column adds up to `orders.tax` of the period.
- An amount under two names is in both rows, once in the total.

## Which orders does it count, and when?
- `pg_tax_report_orders_sql()` is the one place: completed and exported orders, and a cancelled order whose money went back or still waits to be given back (`refund_status` manual_required, failed or pending). The One-Stop Shop Report asks it too. By order day in the site's time zone, after the discount, in base currency.
- A return that was filed never changes afterwards: an order cancelled later by its refund stays in the period of its own day. The Order Report leaves such an order out; the page says so. An order that was never paid is out once cancelled. Until #22906 a paid one cancelled left its period until "Mark refund as processed".
- `UNIX_TIMESTAMP()` in SQL cuts a year in the server's zone, not the site's: a check by hand takes the bounds from PHP.

## Where does the tax inside shipping and charges stand?
- In a column of its own, "Tax in shipping and charges", on top of `orders.tax` (those prices hold it), shown only when a charge holds tax. Tax left = Tax + that column - Tax refunded.
- For an order with named taxes it is the stored parts. For any other order it is counted when the report is read, by the rule of its invoice (`pg_order_charges_taxed()`, `pg_orders_shipping_apart()`, `pg_order_charge_taxes()`). Known limit: a change of "Tax on shipping and surcharges" in the settings changes that column of past periods for these orders alone.

## In which period does a refund stand?
- On its own day (`order_refunds.created_at`), also when the order is from an earlier period. A row of amount 0 (store credit points) counts nothing.
- Ways back with no `order_refunds` row: goods exchanged (tax-report-exchanges.md), a payment voided at the cancellation, "Mark refund as processed", and gift card money given back by hand. The void and the mark set `orders.refunded_at`: what the rows do not hold counts on that day, or on the order's own day where the mark has no day (older data), so the order nets to 0 there and is still seen. Known limit: the gift card has no day and shows nowhere; the page says so.
- A refund that names lines (a return, or the lines chosen on the order's page) takes the tax of those lines, for orders with and without names; any other takes it by money back / paid, never more than is left under a name.

## How is it read?
- `includes/fn/tax_report.php`, loaded by the page alone: `pg_tax_report_read($from, $to)` then `pg_tax_report_rows()`; the screen, the CSV and any later API answer use these two.
- Discount, charges and money back are worked out by the functions of `tax_parts_order.php` that the single order uses (`pg_order_tax_lines_settled()`, `pg_order_charges_with_tax()`, `pg_order_tax_of_money_back()`), over 500 orders at a time; no query per order.
- Measured 2026-12-26 on the sandbox, 50,000 orders with 150,000 lines and 12,500 refunds: a year 4.6 s and 506 queries, a quarter 1.2 s, a month 0.4 s and 49 queries; 96 MB at most.

Related: docs/memory/commerce/tax-named-parts.md, docs/memory/commerce/tax-named-parts-doors.md, docs/memory/commerce/tax-oss-report.md
