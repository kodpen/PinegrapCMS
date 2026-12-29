---
name: erp-account-csv-import-reading
description: How the ERP accounts CSV import reads a file (empty rows, sep= line, UTF-16) and matches rows: the e-mail rule across tax numbers, two rows of one file, TL/TRL currency, Turkish headings
---

## What does the reader skip or convert?
- `erp_import_to_utf8()`: a UTF-8 mark is dropped; a UTF-16 file with its mark (Excel's "Unicode Text", tab separated) is converted (#13183: its NUL bytes passed as UTF-8 and no heading mapped); other bytes in the "Character set" picked on the form (`core/csv-set-byte-readers.md`), else, when not UTF-8, in the code page of the site's own language (`core/text-file-code-pages.md`).
- `erp_import_read()`: a row whose cells are all empty is a blank line (Excel saves formatted empty rows as `;;;`, which came out as failed rows "Name is missing."); Excel's `sep=;` line before the header is skipped. A row keeps its line in the file for the error list.

## How is a row matched to a card?
- Tax number first (`erp_account_by_tax_number()`, separators aside), then the Account ID column of the export, then e-mail, then the exact name when the row has neither. One account of that name with another phone is a row error; of several, the one with the row's phone, else a row error (`erp_import_title_pick()`). A phone is the same with or without its country code (`erp_import_phones_differ()`). The ID, the damaged numbers and the unchanged rows: `erp-account-csv-reimport.md`.
- An e-mail match counts only when the row or the card has no tax number, or both carry the same one (`erp_import_email_match_usable()`). Before #13183 two firms of one bookkeeper sharing an address: the second row updated the first firm and wrote its own number over the first firm's.

- Of several usable accounts of one e-mail the one with the row's name is taken, of none of that name the row is a new account (`erp_import_email_pick()`). One account alone is taken under any name, so a name can be corrected, unless rows without a tax number give the address two names (`erp_import_shared_emails()`).
- Before #23098 an owner of two flats, two accounts with one address, lost the second flat as "Duplicate of row n", or the first flat's account took its name.

## How are two rows of one file one account?
- `erp_import_file_duplicate()` by the same rules: the same number, the same e-mail unless the numbers differ or neither has one and the names differ, the same name for rows with neither, unless their phones differ. Keyed by one key only, a row with a number and an e-mail and a later row with only that e-mail each opened an account. The later row is skipped as "Duplicate of row n".
- Two rows that match one stored account by different keys (one by its tax number, a later one by its e-mail or name) are one account too (`erp_import_claim_existing()`): the later row is skipped as "Duplicate of row n". Before (bug hunt 2026-12-17) both were planned as updates, the later one wrote over the earlier and the result counted the account twice.

## Which cells are read leniently?
- A row without a country takes `erp_default_country_code()` (`countries.default_selected`), not `'TR'`.
- Currency: TL, TRL (Paraşüt's code, what the Paraşüt export writes), YTL and ₺ are TRY (`erp_import_parse_currency()`); they were refused as "Currency not enabled.".
- Headings: "Ünvanı", "Cari Ünvanı", "Firma Ünvanı", "Ticari Ünvan", "Vergi Kimlik No", "T.C. Kimlik Numarası", "TCKN/VKN", "Vergi No / TCKN" map by themselves; a new synonym must not name a second field.

## Tests
- `tests/erp_accounts_import_hunt_test.php`; `tests/erp_account_input_checks_test.php` (numbers differing in separators are one row).

Related: docs/memory/erp/erp-account-csv-import-export.md
