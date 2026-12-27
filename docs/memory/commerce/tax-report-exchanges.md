---
name: tax-report-exchanges
description: How the Tax Report takes back the tax of goods exchanged for others: as a return of the first order, line by line, on the day the exchange order was made; a cancelled exchange counts nothing
module: tax_report_exchanges
---

## Which tax does an exchange take back in the Tax Report?
- The returned goods count as a return of the first order, with that order's own tax, rate and place, on the day the exchange order was made. The exchange order itself is a sale of its own day with its full tax. Before #21809 the report kept both taxes: 100.00 + 8.25 exchanged for 110.00 + 9.08 said 17.33 left, now 9.08.
- An exchange writes no `order_refunds` row. `pg_tax_report_exchanges_add()` (`includes/fn/tax_report_exchanges.php`) adds one in memory for what the return paid (`pg_order_return_paid_now_sql()`), with the return's lines and the group `return <id>`. It is loaded by `tax_report.php` alone.
- Shipping's tax stays: a return's worth never holds shipping.

## What if the new goods cost less, or only some lines were exchanged?
- The exchange day takes the lines' tax by paid / worth. The money given back later for the rest of the return is in the same group and takes only what is left of the lines' tax, on its own day. So no tax goes twice.
- With several returned lines of which one is exchanged, the share is of the return's lines together: which line was exchanged for which goods is stored nowhere. The sum is right once the rest is refunded.

## What does a cancelled exchange count?
- Nothing: `pg_tax_report_exchange_kept_sql()` leaves a cancelled exchange order out even when its difference was refunded, and its return counts once refunded or exchanged again. The One-Stop Shop Report asks the same condition.
- An exchange cancelled in a later period therefore changes the period it was made in; the page says so.
- What was given back by hand of the return's part counts on the day of that refund.
- A first order cancelled after its goods were exchanged stays in, like one whose money went back.

## Do the other tax figures agree?
- The ERP's VAT report: `erp_vat_uninvoiced_orders()` takes the exchanged goods' share off too, on the order's own day, as it does with a refund.
- The Order Report, `GET /reports/sales` and the assistants' reading of it show tax as charged and take no refund off: 17.33 in the example, the Tax Report's "Tax" column.
- Known limit: with the ERP off, the accounting sync (Xero, QuickBooks) sends refunds from `order_refunds` rows, so it sends none for exchanged goods.

Related: docs/memory/commerce/tax-report-orders.md, docs/memory/commerce/order-exchange-press.md, docs/memory/erp/erp-vat-report.md
