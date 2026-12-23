---
name: import-users-shortened-numbers
description: Import Users leaves a number the spreadsheet shortened to 9,05321E+11 empty and names it, with Import Contacts' reader; what else that brought, which other imports lack it
module: ecommerce
---

## What does Import Users do with 9,05321E+11?
- In a phone, fax, zip code, member ID or affiliate code column the cell is left empty and named on View Users: "Line n: Column mobile_phone: the spreadsheet shortened the number to …". The user and the rest of the contact are imported. Before, the text itself was stored without a word (PR #18636).
- `pg_user_import_contact_row()` reads each cell through `pg_contact_import_value()` (`core/contact-import-shortened-numbers.md`), no reader of its own. `import_users.php` loads `includes/fn/contact_import.php`; a test calling the function loads it too.
- First zeros and a plus sign stay as the file has them.

## What else came with that reader?
- An expiration date written 2026/12/31, or with its midnight after it, is read; a commission rate that is no number from 0 to 100 is left empty and named, as in Import Contacts.

## Which imports read dates or numbers without the two rules? (read 2026-12-23)
- None of the four with a date column: Import Contacts, Import Users, Import Key Codes and Import Submitted Forms say the date order before the import (`import-date-order-line.md`).
- Import Products leaves a shortened gtin, mpn or code of a new product empty with the same sentence (`commerce/product-import-saved-numbers.md`).
- Import Tracking Numbers and Import Key Codes refuse a shortened number; Import Short Links reads only year-first times.

Related: docs/memory/core/import-users-hunt.md, docs/memory/ui/submitted-forms-import-date-order.md
