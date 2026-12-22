---
name: erp-account-csv-reimport
description: ERP accounts CSV edited in a spreadsheet and imported again: match by Account ID, damaged numbers keep the stored value, unchanged rows counted apart, headings in every panel language
---

## How does a row whose name or e-mail was changed find its account?
- By the export's Account ID column (field `account_id`), asked after the tax number and before the e-mail and the name. The preview badge says "matched by account ID". Before (PR #17991) a renamed account without a tax number was opened a second time.
- The ID alone is not enough: `erp_import_id_match_usable()` wants the row and the account to share the tax number, the e-mail, the name or the phone, as a file of another site numbers its accounts by itself.
- An ID that exists here, shares nothing with its account and finds no other account is a row error, not a new account. An unknown ID is ignored.
- The ID is never written, and the template file leaves the column out.

## What happens to a number the spreadsheet damaged?
- Tax number, phone and postcode: where the cell is only what a spreadsheet left of the stored value (06100 saved as 6100, a lost plus sign, 1,23457E+15), the stored value stays: `erp_import_restore_numbers()` with `pg_sheet_damaged_number()`.
- A shortened number with no account to take it from is a row error that says to format the column as text.

## What is an unchanged row?
- `erp_import_changes_nothing()`: the row is not written, gets no audit entry and no new modified date, and is counted under "No change" in the result, not under Updated.

## Which languages does the file read in?
- The export's headings and words in Turkish, German, Spanish and French beside the English source, whatever the panel's language is now. The words are literals in `includes/erp/import.php`; `tests/erp_account_csv_roundtrip_test.php` compares them with the language files, so a changed translation of a heading needs its word there too.

## Tests
- `tests/erp_accounts_reimport_test.php`, `tests/erp_account_csv_roundtrip_test.php`.

Related: docs/memory/erp/erp-account-csv-import-reading.md, docs/memory/platform/spreadsheet-round-trip.md
