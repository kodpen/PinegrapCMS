---
name: erp-aging-same-name
description: Two ERP accounts of one name on the aging report, its CSV and Excel files, the ERP dashboard's overdue list and the Invoices list opened from a figure: the words that tell them apart
---

## How does the aging report tell two accounts of one name apart?
- In the words of the forms' account lists, `erp_account_list_labels()`: "Johann Huber (tax number · city · #7)", only where a name repeats on the page. Before PR #21587 both rows read the bare name.
- `erp_aging_labelled()` (`includes/erp/aging.php`) gives each account its `label`; the table, the print, the CSV and Excel files, the deposit lines under the table and the dashboard's overdue list print it, never `title`. It reads tax number and city for the repeated names alone; an account that is gone shows its number.
- The Invoices list opened from a figure names the account in its "Showing" line by `erp_account_labels()`, which compares it with every account of the books; the bank statement's buttons use it too (`erp_bank_suggestion_labels()`).
- The API's aging answer keeps `title` with the account's `id`.

Tests: `tests/erp_same_name_accounts_test.php`. Related: docs/memory/erp/erp-aging-and-due-date.md
