---
name: csv-set-on-import-forms
description: The "Character set" choice of the import forms (PRs #20641, #20681): one shared select, how the pick reaches the reader, where a form says "Read as …", a refused pick, which importers have none
module: core, import_dates, contact_import, list_import_run_screen, record_import, shipping_import, order_payments_file, sheet_import
---

## Which import forms ask for the character set?
- Import Contacts, Import Users, Import Products, Import Submitted Forms (adding and correcting records), Import Key Codes, Import Campaign Profiles, Import Tracking Numbers, Import Payments and a data table's "Import from file". Each reads its file with [[csv-read-in-a-picked-set]].
- The accounts import, bank statements, Import Short Links, Import notes and Translations > Import CSV, which hold the file's bytes: [[csv-set-byte-readers]].

## Which functions does an importer use?
- `pg_csv_set_field($picked, $told, $small, $help)` (`includes/fn/core.php`) draws the select, posted as `encoding`: "Find it from the file" (no pick), UTF-8, then `pg_office_csv_sets()`. No second list.
- `pg_csv_set_posted()` is the pick for `pg_csv_open()`: '' for a workbook, whose rows `pg_sheet_import_upload()` wrote as UTF-8 (`from_workbook` in `$_FILES`); read in the pick, they would come out as other letters.
- `pg_csv_read_text($read)` is said in the result; `pg_csv_open_message($error, $read)` refuses. Both are escaped by the caller.
- `pg_csv_set_told($read)` is either of them, for a form that asks about the file before the import.

## Where does a form say what it read?
- Before the import, under the select: Import Contacts, Import Users, Import Key Codes and Import Submitted Forms (`read_dates`, `set` in the answer) and Import Products (`read_units`). Another set chosen asks again.
- Import Products sends only the first 1 MB of a longer file: it is cut back to its last whole line, or half a letter would refuse a right pick, and nothing is said of its set, as the rest may be in another.
- In the result: a notice, or a line over the rows. In a preview: the Summary of a correction ("File"), the review of Import Payments, a data table's confirmation.

## What happens with a pick the file cannot be in?
- It is refused before a row is written, naming the line, and the form comes back with the pick chosen. A data table's import window opens again with the reason in it.
- Import Key Codes and Import Contacts refuse a file on their own form, with the choices made. Before, it was a page of its own with a "Go back" link.

## Does the second step read the same text?
- The preview of a correction keeps its plan, Import Payments its table in the form, a data table's import its rows: nothing is read twice, so the pick is not carried, only what was read (`set` in the state, `read_as` in the form).
- Import Contacts and Import Users keep the rows they read, so one that was cut off goes on in the first set ([[list-import-goes-on]]).
- A restore file of a correction is known by its content; a pick changes nothing about it.

## Which importers have no choice?
- The bulk product drafts ([[csv-set-byte-readers]]). Supplier feeds have it on their own form (`commerce/supplier-feed-character-set.md`), the API's routes as `encoding`.
- The platform exports of `import.php`, read as UTF-8 by byte offset (`platform/import-csv-cells.md`).

Tests: `tests/csv_set_on_import_forms_test.php` walks every caller of the readers and names the ones left out.
