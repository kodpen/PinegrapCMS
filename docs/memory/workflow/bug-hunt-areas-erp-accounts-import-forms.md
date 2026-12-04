---
name: bug-hunt-areas-erp-accounts-import-forms
description: The bug hunt of the ERP account forms, quick add, the accounts list, the accounts CSV import and the tax number lookup (2026-12-04): what it fixed, what it read clean
---

## Which area was hunted?
- Add Account and Edit Account (`add_erp_account.php`, `edit_erp_account.php`, `includes/erp/account_form.php`), the New account dialog (`erp_account_quick.php`, `includes/erp/account_quick.php`), the accounts list (`erp_accounts.php`, `includes/erp/accounts.php`), the accounts import (`erp_accounts_import.php`, `includes/erp/import.php`) and the tax number lookup (`erp_taxpayer_lookup.php`).

## What did the hunt's PR fix? (#13183)
- Accounts import: a row of separators only (Excel's formatted empty rows) came out as a failed row "Name is missing."; Excel's `sep=;` line was taken as the header and the real header as a data row; a UTF-16 "Unicode Text" file passed as UTF-8 with NUL bytes, so no heading mapped.
- Accounts import: a row matched by e-mail updated a card that carries another tax number (two firms of one bookkeeper), writing the row's number over it; now that row opens its own account.
- Accounts import: a row with a number and an e-mail and a later row with only that e-mail each opened an account; the second is now "Duplicate of row n".
- Accounts import: "Ünvanı", "Cari Ünvanı", "Vergi Kimlik No", "TCKN/VKN" headings stayed unmapped; a TL or TRL currency cell was refused as "Currency not enabled.".
- Tests: `tests/erp_accounts_import_hunt_test.php`.

## What was read clean?
- VKN and TCKN check digits (`erp_edoc_tax_number_valid()`): the VKN's "9 when the remainder is 0" rule holds, since 2^k is prime to 9; the template's 1234567890 passes.
- Header folding of Turkish letters (İ, I, ı, Ş, Ü) and the delimiter count outside quotes; Windows-1254 bytes.
- The New account dialog: the tax number is checked for every card, active or passive, and the button is held while it sends; Add and Edit Account: the taken check, the opening balance sign ("Positive when they owe you"), the period lock before the card is saved, the currency locked once there are movements.
- There is no delete of an account (passive instead); the tax number Query endpoint's gates match the dialog's.

## What was left?
- A VKN beginning with 0 loses it when Excel reads the column as a number; the row is refused with the 10-digit message, and padding it back was not guessed.

Related: docs/memory/workflow/bug-hunt.md, docs/memory/erp/erp-account-csv-import-export.md
