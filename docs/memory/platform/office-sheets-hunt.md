---
name: office-sheets-hunt
description: Bug hunt of adding, renaming, deleting and moving an .xlsx sheet (office_sheets.php through pg_office_xlsx_save(), 2026-12-18): what was fixed, what read clean, what was left
module: office_sheets
---

## What was hunted?
- `includes/fn/office_sheets.php` as the file window and a channel's preview use it through `pg_office_xlsx_save()`: Add, Rename, Delete and Move of a sheet, and their refusals.
