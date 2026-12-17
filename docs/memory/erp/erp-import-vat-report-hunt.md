---
name: erp-import-vat-report-hunt
description: The bug hunt of the ERP Import Accounts screen and the VAT report (2026-12-17): files read, what it fixed, what read clean, what was left
---

## Which files did the hunt read?
- `erp_accounts_import.php`, `includes/erp/import.php`, `erp_vat_report.php`, `includes/erp/vat_report.php`, with `erp_account_save()`, `erp_accountant_documents()` / `_lines()` / `_document_figures()`, `erp_expenses_period()`, `erp_profit_period()` and `erp_profit_months()`.

## What did it fix?
- Import: two rows of one file that match one stored account by different keys (tax number on one, e-mail or name on a later one) were both updates of it; the later wrote over the earlier and the result counted two updates. The later row is now "Duplicate of row n" (`erp_import_claim_existing()`, `erp-account-csv-import-reading.md`).
- Import: a multi-file post (`file[]=`) reached the upload checks as arrays: "Array to string conversion" and the refusal "Array is larger than …". The screen drops such a post as no file, as `add_comment.php` does.
- VAT report: a workbook that could not be written went back to the bare address, so the failure showed over this month instead of the period asked for. It now returns to that period.
- Tests: `tests/erp_accounts_import_claim_test.php`, `tests/erp_vat_report_export_test.php`.

## What read clean?
- Import: the read-only accountant is refused on arrival (`validate_erp_access($user, 'write')`); BOM, UTF-16 and Windows-1254 reading; delimiter by count outside quotes with the `sep=` line; blank rows; the e-mail rule; the batch rollback (a failed batch marks every row of it failed); the update writes only mapped, non-empty cells and keeps the currency of an account with foreign movements; no opening balances are imported, so no money or period lock is touched.
- VAT report: drafts never read, cancelled documents and expenses listed and never added; an invoice with a return cannot be cancelled, so a return is never counted against a cancelled invoice; By rate adds up to the Summary (`erp_vat_line_bases()`); months, quarters across the year end, the from–to swap and two-year cap; array values in the period address.

## What was left?
- A document from before lines kept their withholding carries it only on its header: it counts in the Summary's withholding but not in "VAT withholding by code" (line-level only). Old data, not touched.
- An Excel number cell drops a VKN's leading zero; the row is then refused as a wrong length. Padding it would be a guess about the file, not a fix.
