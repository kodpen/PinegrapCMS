---
name: panel-files-round-trip-second-hunt
description: Files the panel gives and takes back, second half (2026-12-29, #23539): notes, designer library and tokens, theme and order CSV, Explorer archives, corrections, backups
module: csv_row_read, designer_library, design_variables, shipping_import, order_payments_file
---

## What came back changed and was fixed?
- Notes, "Export all": a `.txt` or `.md` attachment came back as a note of its own and its link led nowhere. It is a file again (`ws_note_import_mark_files()`).
- My library: a rule with a nested rule, a brace or `;` in a string, or `@media (width < …)` was cut or refused on import (`pg_library_css_body_ok()`). An export over 1 MB, which Import refuses, now says so at once.
- Design tokens: a font name with a blank or a leading digit lost its quotes.
- Explorer, Extract: an entry that did not come out (password, damaged, not writable) was skipped and the answer was "extracted". Each is named (`pg_explorer_zip_entry_write()`).
- System Theme CSV, tracking numbers (`pg_shipping_import_read()`), payments file (`pg_order_payments_file_csv_rows()`): a cell with a backslash at its end or before a quote ran into the next cells and rows. All read with `pg_csv_row_read()`.

## What agreed on a sandbox?
- Notes (35, with 15 attachments), data tables (CSV, .xlsx), iCalendar (12 items), an Explorer archive packed and extracted, byte for byte.
- "Correct existing records" (37 records, 9 field types): the unchanged export counts 37 as the same; with every answer wiped it corrects all 37; the exact restore puts back what stood.
- Backup: the dump loaded by the restore's own steps gave 505 tables with equal checksums and definitions; blobs, emoji, NULL beside '' and 0, microseconds, JSON and a generated column too.
- By test only: 3,000 made-up token models, the library's rules.

## What is different by rule, not a fault?
- Spaces at the ends of a text and blank lines at its start go; CRLF becomes LF.
- A note without a title gets its first line; `[[Name]]` becomes a link. A calendar item's title loses its line break, an empty one is "Busy".
- A note's pin and its group are not in the file, and nothing says so: open question.
- An archive holds no file description.
- A `BIT` column wider than 8 bits is cut by the dump library; no table of ours has one.

## Which files have only one side?
- Only taken: designer packages (HTML, ZIP), a board's JSON (Trello's). Only given: tax-exempt orders (`import.php?export=tax-exempt`). No file at all: mind maps, flows (templates and shares are records).

## What was read in code only?
- Binned forms: refused by the import and hidden from its list. Restoring a backup's files: `backup-restore-4-hunt.md`.

Tests: `tests/shipping_import_test.php`, `tests/order_payments_file_test.php`, `tests/theme_csv_import_test.php`, `tests/explorer_handle_zip_test.php`, `tests/workspace_notes_import_test.php`, `tests/designer_library_test.php`, `tests/design_variables_tokens_test.php`.

Related: docs/memory/platform/panel-files-round-trip-hunt.md, docs/memory/core/csv-escape-argument.md
