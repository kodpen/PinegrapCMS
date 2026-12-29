---
name: list-view-export-erp-values
description: Typed cells of the ERP lists in the view export (VX5 and the list export hunt): number, money and date columns, the one-currency rule, the signed balance
---

## Where are the values given?
- `includes/erp/list_export.php` (gate `PG_ERP_ENTRY`, loaded by the nine screens, not by the ERP bootstrap): one helper per list wraps the row's cells and adds `pg_list_cell_export()` values read from the record. The cell's HTML, the sort values and the queries stay as they were.
- `erp_list_export_account()`, `erp_list_export_invoice()`, `erp_list_export_waybill()`, `erp_list_export_till()`, `erp_list_export_inbox()`, `erp_list_export_stock()`, `erp_list_export_stock_minimum()`, `erp_list_export_stock_plan()`, `erp_list_export_account_price()`. A column the row lacks (the e-Document column without a provider) gets nothing.
- Test: `tests/list_view_export_values_erp_test.php` (rows from made-up records, and each screen calls its helper).

## Which columns are typed?
- Accounts: Balance, money in the home currency.
- Invoices: Date and Due Date as dates; Tax, Total, Outstanding as money in the document's currency.
- Invoices, a return: its total has no sign, so Direction says "Sales Return" (`erp_invoice_direction_html()`); the search box finds it by the word, `!return` leaves it out.
- Delivery Notes: Date and Shipment Date as dates, Lines as a number.
- Tills: Movements as a number, Balance as money.
- Incoming e-invoices: Date as a date, Total as money.
- Stock and cost: Stock as a number, Average cost, Last purchase and Stock value as money (home currency; the purchase date line is not in the file). A product whose stock is not tracked keeps "Stock not tracked" and the value's dash.
- Minimum stock: Stock and Minimum as numbers (the Low badge is not in the file; no minimum keeps its dash).
- Stock plan: Stock, Units a day (two decimals, as shown), Days left and To order as numbers; Runs out and Order by date as dates. A dash (no history, no day) keeps its text.
- An account's prices: List price, Account price and Net price as money, a price finer than a hundredth as a number with all its decimals (0.085), Discount % as a number (12.5); no price or discount keeps its dash.
- Until #14863 these four lists wrote every figure as shown text ("1.250,00 ₺", "12 Low"): the VX5 step had typed only the five lists above.
- Account matching (`erp_account_sync_*`): no number, money or date column; nothing to type.

## When does an amount stay text?
- Money is typed only while every row of the list is in the home currency (`erp_list_one_currency()`, an empty code counts as home): Invoices and Incoming e-invoices by each document's `currency`, Tills by each till's `currency` while foreign currency is on (off, every till is shown in the home currency).
- One foreign row keeps the whole column as its shown text, as `list-view-excel-export.md` says: a column of mixed currencies has no sum. Dates and counts are typed either way.
- Accounts' Balance is the cached home-currency balance; the foreign-currency line under it is not exported apart.

## Why is an account's balance signed in the file?
- The screen shows the amount without its sign and the side in Direction ("owes you", "you owe"). The file keeps the stored sign: positive is owed to the shop, negative owed by the shop, so a sum over the column is the net position. A till's balance is signed on screen and in the file.

## Which dates are empty?
- Invoices' Due Date only where the screen shows one: a numbered invoice, not a draft or a return. A delivery note without a shipment date is an empty cell. The day-count pills of the due cell ("3 days overdue") are not in the file: the cell is the date.

Related: docs/memory/ui/list-view-export-core.md, docs/memory/ui/list-view-export-printed.md, docs/memory/ui/list-table-erp-lists.md, docs/memory/erp/erp-money-and-currency.md
