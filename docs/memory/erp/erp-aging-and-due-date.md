---
name: erp-aging-and-due-date
description: Single source for ERP due dates and aging (includes/erp/aging.php): point-in-time open amounts, buckets, filters, and payment_days default due dates.
---

## Where does aging and overdue logic live?
`includes/erp/aging.php` is the single source; a new due view is fed from here and writes no query of its own.
- `erp_aging_invoices($direction, $date, $filters)` returns invoices open on that date: point in time, so settlements/returns after the date are not deducted and later-issued documents are absent.
- `open_base` is the open part's share of the booked total, so at the invoice's own rate (`erp_aging_open_base()`), in whole units of a home currency without decimals. Before PR #20438 it was the booked total less the payments' home figures: with 0.07 USD left of 1,072.50 it read 746.02 TRY, or 0 after payments at higher rates.
- `open_ledger` is that old difference, unclamped: only for a figure set against the ledger's balance (`erp_storefront_paid_orders_off()`).
- Buckets by `erp_aging_bucket()`: ≤0 / 1-30 / 31-60 / 61-90 / 90+.
- `due_date = 0000-00-00` counts as the invoice date (`erp_aging_due_sql()`).
- Readers of these functions: report `erp_aging.php` (`?csv=1` same table, no log; `erp_aging_csv()` passes the account title through `pg_csv_formula_guard()`, never the amounts), list badges, filters `?filter=overdue|due_week|open` plus `direction` / `account_id` / `bucket` / `as_of`, and dashboard cards.
- The report reads only `due_date`. Its Unallocated column is the money on the account (`erp_aging_report()`, `erp-money-on-account.md`).

## How are two accounts of one name told apart?
- In the words of the forms' account lists, `erp_account_list_labels()`: "Johann Huber (tax number · city · #7)", only where a name repeats on the page. `erp_aging_labelled()` gives each account its `label`; the report, its CSV and Excel files, the deposit lines and the ERP dashboard's overdue list print that, never `title` (PR #21587).
- The Invoices list opened from a figure names the account by `erp_account_labels()` in its "Showing" line, compared with every account of the books; the bank statement's buttons use it too.

## Why is an invoice that reads paid still in today's aging?
- A settlement dated after the as-of date (a cheque receipt keeps its own date, `erp-till-future-date.md`) already counts in `paid_total` and `status`, but not in the as-of sums. `erp_aging_where_sql()` narrows a today-or-later scan to open status OR a settlement dated after the as-of date; a past date is not narrowed. Before this, such an invoice vanished from today's aging. Test: `tests/erp_aging_future_settlement_test.php`.
- A return dated after the as-of date (the return form takes any date from the invoice's on) counts in `status` the same way, so the scan also keeps an invoice with a non-cancelled return dated after the as-of date. Before this, an invoice part-paid and covered by a later-dated return left today's aging, the dashboard cards and the cash forecast while still owed.

## How is the due date defaulted? (4.53)
- Sources: `erp_accounts.payment_days` and `config.erp_default_due_days` / `ERP_DEFAULT_DUE_DAYS`.
- One helper, `erp_account_due_date($account_id, $issue_date)` (`accounts.php`): account > store > invoice date.
- Read once when the document is written (`order_bridge`, `erp_manual_header_build()`, and a due left blank in the invoice header form); the written date is never overwritten, a return keeps the invoice date.
## Can a due date fall before the invoice date?
- No: `erp_invoice_draft_save()` (form and API) refuses it on `due_date`, and `erp_invoice_issue()` refuses an older draft that has one (`erp_invoice_due_before_issue()`; no due date is never early). Quotes and purchase orders keep their own checks. Before PR #4516 (#4437) such an invoice was overdue the day it was issued.
- A draft whose stored due date is the term's date for its stored date moves with a new date on the draft screen (`erp_invoice_due_date_redated()`); a typed due date stays. Test: `tests/erp_invoice_manual_test.php`.

- CSV account import/export carries the field with the label "Vade (Gün)" (after Notlar).

Related: docs/memory/erp/erp-account-csv-import-export.md
