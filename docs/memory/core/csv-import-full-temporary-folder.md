---
name: csv-import-full-temporary-folder
description: A CSV import with a full temporary folder: pg_csv_open() refuses a copy that did not fit (error 'write'), what each caller says, how a caller that does not check is stopped, how it is tested
module: core, shipping_import, supplier_feed, contact_import, submitted_form_import
---

## When does an import need the temporary folder?
- `pg_csv_open()` copies a file that is UTF-16, holds a line that is not UTF-8 or breaks its lines with a lone CR, or holds each row in one cell ([[csv-rows-in-one-cell]]), into `php://temp`. Past 2 MB that is a file in the system's temporary folder. A plain UTF-8 file is read where it is and needs no room.

## What happens when the copy does not fit?
- `pg_csv_open($path, $error)` answers `false` and sets `$error` to `write`; `open` is a file that cannot be opened, `rows` one whose rows cannot be taken out of their cells. `pg_csv_open_message($error)` has the sentence: "The server could not write a temporary file." or "The file could not be read."
- Symptom before: a file of 60,000 rows was imported empty ("The file was empty.") or up to where the room ended, reported as a success.
- Every write goes through `pg_stream_write_all()`, and `pg_csv_copy_finish()` compares the size kept with the bytes written: when `php://temp` moves its first 2 MB from memory to disk it does not say that they did not fit.

## What does each caller do?
- Import Products, Import Users, Import Submitted Forms, Import Campaign Profiles: check the handle, come back to their own form with the sentence at the file field and the choices made; nothing is imported.
- Import Key Codes: the sentence on its form, as its other refusals ([[csv-set-on-import-forms]]).
- Import Contacts: the same, on its form (#18192: until then it and the first three were stopped at the header line, the choices of Import Users lost).
- Translations > Import CSV: `pg_tr_csv_import()` answers the sentence in `error`; which files need the room: `ui/translations-screen-csv-import.md`.
- Import Tracking Numbers: `pg_shipping_import_read_file()` answers null with the reason, shown in the result. The screen takes at most 1 MB, so only a file of mostly three-byte letters (€, curly quotes) grows past 2 MB there.
- Supplier feeds: `pg_supplier_feed_read()` answers the error `write`; the preview shows it and a running sync stops with it.
- A caller that does not check: `pg_csv_read_separator(false)` ends the request with the sentence (`output_error()`). Reading on would be a server error on PHP 8, and on PHP 7 `fgetcsv()` answers null, on which a loop that waits for `false` never ends.
- Short links (`pg_short_link_csv_rows()`) are read in memory and need no temporary folder.

## How is it tested?
- `tests/csv_import_full_folder_test.php`, with `tests/helpers/full_disk.php`: no room, room for less than 2 MB, room for a part past them, room enough.
- On a sandbox: a small tmpfs, filled, as `sys_temp_dir` of the PHP server, with `upload_tmp_dir` elsewhere so the upload itself arrives.

Related: docs/memory/platform/disk-full-hunt.md, docs/memory/core/csv-line-endings.md
