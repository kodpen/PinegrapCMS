---
name: bug-hunt-areas-erp-ledger-withholding-drawer
description: The bug hunt of the ERP ledger core, VAT withholding and the lists' side drawer (2026-12-10): what it fixed, what was read clean, what was left
---

## Which area was hunted?
- `includes/erp/ledger.php` (erp_tx_*, `erp_query()`, `erp_account_post()`, `erp_account_refresh_balance()`, `erp_account_statement()`), `includes/erp/withholding.php`, `includes/erp/drawer.php` with `get_erp_drawer.php` and `assets/js/erp_lists.js`.

## What did the hunt's PR fix?
- PR #14849.
- The invoice drawer showed the whole VAT beside the amount payable (`grand_total`) and no withheld part, so a TEVKIFAT invoice's figures did not add up. It now has a "VAT withholding" line with the part taken off, as the invoice screen prints it (`erp-vat-withholding.md`).
- The account drawer of an account kept in another currency showed only the base-currency balance; the list and the account screen also show the own-currency position. The drawer now adds it, summed from the same ledger rows in the account's currency, the way `erp_account_refresh_balance()` derives `balance_fc`.
- Test: `tests/erp_drawer_hunt_test.php` (a PHP process of its own with a fake db layer).

## What was read clean?
- Transaction depth: one counter, nested begins counted, rollback resets it whatever the depth, commit only at the outermost level.
- `erp_account_post()`: refuses a negative amount and a locked date, a base movement is its own base value, a foreign one converted once.
- Statement: opening before the window, rows by date then id, running balance in base; refresh derives both caches from the ledger.
- Withholding code list against GİB v1.38: 601–627 shares and the full codes 801–825 match.
- `get_erp_drawer.php`: ERP gate, one scalar id, 404 JSON for an unknown type or record; the script drops a late answer of an earlier click.

## What was left?
- `erp_lock_refused()` leaves its reason in a global that only `erp_db_error()` clears; a caller that never asks for the error could see an old lock reason on a later failure in the same request. No such caller was found, so no fault was built.

Related: docs/memory/workflow/bug-hunt.md, docs/memory/erp/erp-vat-withholding.md, docs/memory/ui/list-table-erp-lists.md
