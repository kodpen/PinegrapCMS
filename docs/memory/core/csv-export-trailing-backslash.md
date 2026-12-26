---
name: csv-export-trailing-backslash
description: My Campaign Profiles > Export and the Forms export write each row with pg_csv_export_line(), so a cell ending in a backslash re-imports without eating the next one (#14067, #20437)
module: core
---

## Why did a cell ending in a backslash break the re-import?
- The export wrote each text cell as `"` . `csv_cell()` . `"`, so `C:\dir\` became `"C:\dir\"`. Import Campaign Profiles reads with `fgetcsv(..., '"', '\\')` (`csv-escape-argument.md`): the closing quote after a backslash is read as text, the cell runs into the next line, the profile gets a wrong body and the next profile is lost (#14067).
- A quote right after a backslash had the same fault: `csv_cell()` doubled it, which that reader does not undo.

## How does the export write a row now?
- `pg_csv_export_line($cells, $text_indexes)` (`includes/fn/core.php`): the cells at `$text_indexes` take `pg_csv_formula_guard()`, then `pg_sheet_import_csv_line()` (`includes/fn/sheet_import.php`) quotes every cell: a quote after a backslash is left undoubled, and an unpaired trailing backslash goes after the closing quote, where `fgetcsv()` adds it back to the cell.
- `view_email_campaign_profiles.php` guards the eleven text cells (name, action item, subject, body, page name, from name, the three addresses, both usernames); the import takes the guard off with `pg_csv_formula_unguard()`.
- The Forms export (`view_submitted_forms.php`) writes its headings and records so too: a title ending in a backslash took the author's cell into itself on Import Submitted Forms.
- A CSV a spreadsheet wrote itself with a cell ending in a backslash (`"C:\"`) is read right by Import Submitted Forms, for new records and corrections: `pg_submitted_form_import_row()` tells the two ways of writing apart by the row (`ui/submitted-form-import-headings.md`).
- The escape character did not change on either side: switching to `''` is a change of its own (`csv-escape-argument.md`).

## How is it held?
- `tests/town_library_hunt_test.php` for the Forms export. `tests/campaign_profile_export_csv_test.php` reads the lines back with the import's `fgetcsv()` call; `tests/csv_import_export_hunt_test.php` checks which cells the export guards.
