---
name: erp-accountant-pack-deposits
description: How the accountant pack names held deposits (members' shares, a loan, a tenant's deposit) that stand in the account balances, on Summary and on Account balances
---

## What does the pack say of a held deposit? (#23171)
- Receivables, Payables and each account's balance stay the ledger's, deposits included: the sums an accountant ties to the books.
- "Summary" says after Payables "Deposits held, counted in the balances" and "Deposits left with suppliers, counted in the balances", each only when there is one.
- "Account balances" gets the column "Deposit held in it" or "Deposit left with the supplier in it" at its end, only when an account has one. An account at 0 that holds a deposit is listed too.
- Before, 476,000.00 of members' shares and a loan read as plain Payables in the pack, while the ERP Dashboard said Payables 0.00 and named the deposits apart.

## Where is it built?
- `erp_accountant_balances()` (`includes/erp/accountant.php`, pure) makes the sheet and the sums; `erp_held_deposit_by_account($as_of)` (`includes/erp/held_deposit.php`) gives each account's deposits in the base currency, on the pack's last day.

Tests: `tests/erp_accountant_pack_bugs_test.php`, `tests/erp_held_deposit_test.php`.

Related: docs/memory/erp/erp-accountant-pack.md, docs/memory/erp/erp-held-deposit-readers.md
