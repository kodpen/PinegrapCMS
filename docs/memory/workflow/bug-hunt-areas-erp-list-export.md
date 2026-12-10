---
name: bug-hunt-areas-erp-list-export
description: Bug hunt of the ERP lists' typed cells for "Export this view to Excel" (2026-12-10, PR #14863): four stock and price lists typed, what read clean, what was left
---

## What was read?
- `includes/erp/list_export.php` and the screens that call it: `erp_accounts.php`, `erp_invoices.php`, `erp_waybills.php`, `erp_cash.php`, `erp_inbox.php`; every other ERP screen that prints a list whole with a `number`, `money` or `date` column. Read only: `includes/fn/list_paging.php` (`pg_list_cell_export()`), the printed export path (`ui/list-view-export-printed.md`).
- Test: `tests/list_view_export_values_erp_test.php`.

## What was fixed?
- Stock and cost (`erp_stock.php`), Minimum stock, Stock plan and an account's prices (`erp_account_prices.php`) gave the export no values: every count, cost, price and plan day reached the file as shown text ("1.250,00 ₺", "12 Low", "26.12.2026"), so the columns could not be added up or sorted. Each now hands its row to its own helper; the columns are listed in `ui/list-view-export-erp-values.md`.

## What read clean?
- The one-currency rule: Invoices and Incoming e-invoices by each document's currency, Tills only with foreign currency on; one foreign row keeps the column as text.
- The account balance keeps its stored sign; the invoice due date only where the screen shows one (numbered, an invoice, not a draft or a return); a delivery note without a shipment date is an empty cell.
- Minor units: every amount is the stored integer, written through `pg_list_cell_export()` with `round()`.
- Account matching has no typed column.

## What was left, and why?
- An incoming e-invoice stored with currency `TRL` is read as TRY when it is imported (`includes/erp/edoc/inbox.php`), but the list counts it as foreign and keeps the Total column as text. A provider sends `TRY`; no fix without a case seen.
- The ERP report screens (aging, VAT, profit) draw their own tables, not `pg_list_table_printed()`, and have no view export.
