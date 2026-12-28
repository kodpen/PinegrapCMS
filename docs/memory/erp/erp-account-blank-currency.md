---
name: erp-account-blank-currency
description: An ERP account whose currency column is empty is kept in the base currency; which doors could write one, why no money could be posted to it, the one function that reads it
---

## What does an ERP account without a currency mean?
- It is kept in the store's base currency: `erp_account_own_currency($stored)` (`includes/erp/fx.php`). A new reader of `erp_accounts.currency` asks it. The CSV export and a base currency move read a blank so too.
- A till has its own reader of the same rule, `erp_transfer_till_currency()` (`erp-receipts-hunt.md`).

## Why could no bank line be posted to such an account?
- Not the bank statement: it takes the till's currency. `erp_account_refresh_balance()`, the last step of every posting, answered false for a blank code as for a missing account. An opening balance, a receipt, an invoice and a bank line were all taken back, with a message that gave no reason. Only a missing account answers false now (PR #21587).
- Edit Account of a blank account with movements, foreign currency on, compared the base code its locked box posts with the blank and refused the save; it compares with the base now.

## Which doors write an empty currency?
- None that opens an account: Create Account, the quick account form, a contact, an order, the counter sale's walk-in, the CSV import (an empty cell too), the API, account sync, an incoming e-document all name the base or the chosen code.
- `erp_account_save()` wrote an empty one it was given, so an update of a blank account (API, CSV import, account sync, Edit Account) wrote the blank back. It writes the base now: a blank row is filled when its card is next saved, and by nothing else.
- The column's default is empty since 2026.4.4 (`'TRY'` before), so only a write from outside these doors leaves a blank row.
- A site with no base currency marked works in USD (`init.php`): its accounts are opened in USD, not blank.

Tests: `tests/erp_account_blank_currency_test.php`.
