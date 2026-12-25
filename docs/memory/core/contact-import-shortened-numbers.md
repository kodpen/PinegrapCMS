---
name: contact-import-shortened-numbers
description: Import Contacts and a number a spreadsheet shortened to 9,05321E+11 (issue #17998): left empty and named by line, which columns, a row with nothing else, mail_status passed over, first zeros
module: contact_import
---

## What does Import Contacts do with 9,05321E+11?
- In a phone, fax, zip code, member ID or affiliate code column the cell is left empty and named: "Line n: Column mobile_phone: the spreadsheet shortened the number to …". The rest of the row is imported. Before, the text itself was stored as the phone number, without a word.
- `pg_contact_import_value()` does it, asking `pg_contact_import_shortened()` (`includes/fn/contact_import.php`), which uses `pg_sheet_shortened_number()`. The columns are `pg_contact_import_number_columns()`; the same text in a name or a description stays as it is.
- A row whose only value was such a number makes no contact (`pg_contact_import_row_empty()`); the result names the number and the row.

## Why are first zeros not reported?
- Import Contacts always makes new contacts, so there is no stored value to compare 6100 with. The help under the file box says to format these columns as text, and that the .xlsx of "Export to Excel" keeps them.

## Why is mail_status not in the warning?
- It is the export's own column (whether e-mail to the address is stopped) and is not imported. `pg_contact_import_export_only()` keeps it out of "These columns were not recognised…"; every other unknown heading is still named. Tested against the headings `view_contacts.php` writes.

Related: docs/memory/platform/spreadsheet-round-trip.md, docs/memory/core/contact-import-cells.md, docs/memory/core/import-contacts-hunt.md
