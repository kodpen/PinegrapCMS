---
name: csv-export-trailing-backslash
description: List exports write plain CSV with pg_csv_export_line(), list imports read it with pg_csv_row_read(), so a backslash at a cell's end or before a quote comes back (#14067, #20437, #23527)
module: core
---

## Why did a cell ending in a backslash break the re-import?
- The export wrote each text cell as `"` . `csv_cell()` . `"`, so `C:\dir\` became `"C:\dir\"`. Import Campaign Profiles reads with `fgetcsv(..., '"', '\\')` (`csv-escape-argument.md`): the closing quote after a backslash is read as text, the cell runs into the next line, the profile gets a wrong body and the next profile is lost (#14067).
- A quote right after a backslash had the same fault: `csv_cell()` doubled it, which that reader does not undo.

## How does the export write a row?
- `pg_csv_export_line($cells, $text_indexes, $separator)` (`includes/fn/core.php`): the cells at `$text_indexes` take `pg_csv_formula_guard()`, every cell is quoted and its quotes are doubled. A backslash is a character as any other, so Excel, LibreOffice and Export to Excel read the file right.
- Until PR #23527 it wrote for `fgetcsv()`'s backslash escape (`pg_sheet_import_csv_line()`): Import read that back, but a spreadsheet showed `C:\"dir" x` with the quotes misplaced, and saved it so.
- Written so: My Campaign Profiles, Forms, Translations, a data table's CSV, the file of records an import could not take.

## How does an import read it?
- `pg_csv_row_read($handle, $separator, $width)` (`includes/fn/csv_row_read.php`): plain CSV and the backslash way, which converted workbooks and files exported before have, told apart row by row (`ui/submitted-form-import-headings.md`). Every list import goes through it: `platform/panel-files-round-trip-hunt.md`.
- In the last row a cell closing on a backslash is a quote open to the file's end, which `fgetcsv()` before PHP 7.4 answers `false` to: the row was lost there. `pg_csv_row_read()` looks at the text all the same.
- A new import reads with it, never with a bare `fgetcsv()`; a new export writes with `pg_csv_export_line()`.

## How is it held?
- `tests/panel_files_round_trip_test.php`; `tests/town_library_hunt_test.php` for the Forms export; `tests/campaign_profile_export_csv_test.php`; `tests/csv_import_export_hunt_test.php` checks which cells the export guards.
