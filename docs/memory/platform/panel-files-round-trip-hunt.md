---
name: panel-files-round-trip-hunt
description: Bug hunt of files the panel gives and takes back (2026-12-29, #23527): which export belongs to which import, what came back changed and was fixed, what read clean, what was left and not tried
module: csv_row_read
---

## Which export is read back by which import?
- Products (CSV, .xlsx): Import Products. Key Codes, My Campaign Profiles, Contacts, Forms, Short Links (CSV, Export to Excel): the import of the same list. Accounts of the ERP (CSV): its account import. Data tables (CSV, Excel): Import into the table. Translations (CSV): Import CSV. Notes (Markdown), calendars (iCalendar), design tokens and library: their own.
- No way back: `spreadsheet-round-trip.md`, "Which lists have only one side?".

## What came back changed and was fixed?
- A cell with a backslash at its end or before a quote (`C:\"dir" x`) moved into the next cells or rows: Products, Key Codes, ERP accounts, Short Links. All read with `pg_csv_row_read()` now.
- The exports written with `pg_csv_export_line()` read right in our import and wrong in a spreadsheet: `core/csv-export-trailing-backslash.md`.
- A text that starts with an apostrophe and `=`, `+`, `-` or `@` lost the apostrophe through an Excel file: Export to Excel, products, data tables (heading and list items too).
- A form's "date and time" at midnight came out of a workbook as a bare day and was refused: `pg_submitted_form_import_value()` takes an ISO day as 00:00.

## What read clean on a sandbox?
- Export, import on the same site, export again, import into an emptied list, in Turkish, German and English; texts with accents, quotes, line breaks, separators, leading zero, `= + - @`, emoji, long text, days of 1955 and 2044: Products CSV, Key Codes, Campaign Profiles, Contacts, Forms. ERP accounts and Short Links too.
- The second import counts every row as unchanged for products, key codes and profiles.
- Through LibreOffice only leading zeros go; products and key codes say so by row.

## What is different by rule, not a fault?
- Contacts: spaces around a text and a line break at the end of the description are trimmed.
- ERP accounts: an empty currency becomes the site's; a state of a Turkish address is left out, its province is the city.
- Forms: a field with no stored value comes back as an empty one.
- `.xlsx`: text over 32,767 characters is cut (Excel's limit).
- Short Links: a target the add screen refuses is refused by the import too, and named by line.

## What was not tried on a sandbox?
- Read by unit tests only: the products' .xlsx, Translations, data tables, Notes, iCalendar, design tokens, the designer library.
- Not tried: designer packages (HTML, ZIP), backups, mind maps and flows, a board's JSON, Notes with attachments, tax-exempt files, orders against shipments and payments (`shipping_import.php` and `order_payments_file.php` still read with the backslash escape), "Correct existing records" and binned forms.

Tests: `tests/panel_files_round_trip_test.php`.

Related: docs/memory/platform/spreadsheet-round-trip.md, docs/memory/core/csv-escape-argument.md
