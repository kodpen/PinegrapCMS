---
name: translations-screen-csv-import
description: Translations screen's Import CSV: which rows of a file are written, which are left as they are (unchanged), and what the import notice counts
---

## Which rows does Import CSV write?
`pg_tr_csv_import()` (`includes/translate/jobs.php`) writes a row whose translation passes `pg_tr_result_check()` and differs from the text stored for the language, as reviewed (or machine with "Import as machine translations (still to be reviewed)"), engine `import`.
A row whose cleaned translation is the stored text, byte for byte (`pg_tr_csv_import_unchanged()`), is counted as unchanged and not written: its status, engine and suspicious flag stay.

## What of a text corrected on the screen after the export?
- Export CSV writes a last column `exported`, `pg_tr_csv_mark()` of the language and the translation. A row that still carries that wording is unchanged when the stored one is another: the later correction stays (#19098). A row edited in the file wins.
- A file without the column (older, or dropped in a spreadsheet), a mark on another row or of another language: read as before, so no edited row is lost. A translation cleared since is written back.

## Why are untouched rows left alone?
Export CSV lists every text with its translation, so a file sent back after a few fixes carries every other row untouched. Before, the import wrote them all: by default every unread machine translation became reviewed (the Machine filter emptied), with the box ticked every reviewed one went back to machine, and all were relabelled as imported. "Approve all" is the way to mark many reviewed. (PR #10372)

## Which files does Import CSV read?
- `pg_tr_csv_import_open()` first converts a UTF-16 LE or BE file with a byte order mark (Excel's "Unicode Text") to UTF-8 (`pg_csv_utf16_mark_encoding()`, `core/csv-line-endings.md`). One without a mark is refused as having no hash column.
- It then steps over the UTF-8 byte order mark, reads a file whose first line break is a lone CR as lines, reads the set picked, else a file that is not UTF-8 in the site language's page (`pg_csv_utf8_handle()`, `core/csv-set-byte-readers.md`) and takes the separator of the header line with `pg_csv_read_separator()`: semicolon, comma or tab. Rows are read with `pg_csv_row_read()` (`core/csv-export-trailing-backslash.md`).
- Before #17099 a UTF-16 file was refused as having no hash column: the CR fix even split its code units (`\r\0\n\0`). Tests: `tests/translations_csv_utf16_test.php`.
- Before #17064 a Windows-1254 file wrote every Turkish translation cut at its first letter outside ASCII, as reviewed, and a tab or CR file was refused as having no hash column.

## What happens with a full temporary folder?
- The posted text is read from memory (`php://memory`), so a UTF-8 or UTF-16 file is imported whole. Only a file with a line that is not UTF-8 is copied (`pg_csv_utf8_handle()`): past 2 MB it needs the folder and is refused with "The server could not write a temporary file.", nothing written.
- Symptom before #18192: a file over 2 MB in any encoding was read empty or cut off, and the part read was imported as a success. Tests: `tests/csv_import_full_folder_test.php`.
- A refused import keeps the tick of "Import as machine translations (still to be reviewed)": sent again without it, machine translations would be written as reviewed.

## How does the export write a cell?
- `pg_tr_csv_build()`: a byte order mark, then semicolon lines from `pg_csv_export_line()`, every cell quoted, plain CSV. Written by `fputcsv()` until #17064, a text ending in a backslash (`C:\`) ran into the next cell and row on import, and that row's translation was lost.

## What does the notice count?
"CSV import: n translation(s) written, n unchanged, n empty row(s) skipped, n row(s) whose text has since changed, n row(s) rejected." (`translations_action.php`); the refused rows are listed under it (`content-translation-result-check.md`).
