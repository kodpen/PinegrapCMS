---
name: csv-import-feedback
description: Contacts, Users, Products, Submitted Forms and Campaign Profiles CSV import: separator from the header line, unknown headings and unused rows named 'Line n: reason'
---

## Which separator do the contacts and users imports read?
- `pg_csv_read_separator($handle)` (`includes/fn/core.php`) reads the header line of a `pg_csv_open()` handle and seeks back to where it started: comma, semicolon or tab, whichever the line holds most (`pg_csv_separator()`, the rule of `pg_key_code_import_separator()`). Excel in Turkish writes `;`. Before, both read `,` only, so a `;` file's header was one unknown cell.
- Separators inside a quoted heading are not counted: `"Last, First, Middle";email` is a `;` file. Before (#7041), the commas in the heading won and every row split on them. An unclosed quote is counted as written.

## What does Import Contacts refuse or name?
- A header with no recognised column is refused (`output_error()`, Go back, the headings found). Before, every non-blank row ran `INSERT INTO contacts (user, timestamp)`: one empty contact per row, added to the checked groups, "N contacts were imported".
- Unknown headings are named in a warning on View Contacts.
- Named per row ('Line n: reason', the line the row starts on, quoted line breaks counted): an invalid e-mail address blanked (the contact is still imported), a unique-mode row whose address is already on file (not imported). Headings are still the English aliases of `convert_column_name()`.

## What does Import Users refuse or name?
- A file without an e-mail column is refused with that reason and the headings found.
- Blank rows (empty, or separators only) are passed over. A row with values but no e-mail address still refuses the file, now with its line in the error list.
- A second row of the file with the same e-mail address or user name passes the database pre-check and is skipped at insert time; it is named in a warning on View Users.
- Lengths, contact cells and a file without rows: `import-users-hunt.md`.

## What do Import Products, Submitted Forms and Campaign Profiles name?
- All three read the separator with `pg_csv_read_separator()`; Import Products only for a .csv upload (a converted spreadsheet is written with commas). Before, a `;` file gave products "No product have been imported or updated." with no reason.
- Unknown headings are a warning on the result screen (View Products, View Campaign Profiles, the Import Submitted Forms screen); for submitted forms one that is no name or label of a field, said before the import too (`ui/submitted-form-import-headings.md`).
- Products: with Update Existing Products off, the row of a product already on file is named ('Line n', n counted among the rows read as in `commerce/product-import-prices.md`). Before, it was dropped uncounted.
- Submitted forms: a file-upload cell naming no file, or a file in a folder the user cannot edit, is named with its field ('Line n' is the file line). An empty file cell is not mentioned.
- Tests: `tests/import_unused_named_test.php` (source checks; the loops need a database), `tests/import_headings_test.php` (heading case, blank rows).

## How is the list capped?
- `pg_csv_problem_list($problems)` turns `array(line, reason)` pairs into texts: the first 20, then 'and n more line(s) that could not be used.'. Not escaped: callers `h()` each line. Also `pg_csv_row_lines()`, `pg_csv_row_blank()`, `pg_csv_headings_text()`.
- Tests: `tests/csv_import_feedback_test.php`.

## Which encoding is a file read in?
- `pg_csv_open()` hands every importer UTF-8 lines: a file that is not UTF-8 is converted from the code page of the site's own language by `pg_csv_utf8_handle()` ([[text-file-code-pages]]); UTF-8 lines stay as they are.
- A wrongly guessed file is read again with its set chosen in "Character set" ([[csv-set-on-import-forms]]); Import Contacts and Import Users have no choice, so there it is saved as "CSV UTF-8" first. Before, Excel's Turkish "CSV (Comma delimited)" stored `Güral` as `G`. Tests: `tests/csv_import_export_hunt_test.php`.
