---
name: csv-line-endings
description: pg_csv_open(), the CSV importers' reader: a UTF-16 file with a mark becomes UTF-8, non-UTF-8 lines are read in the site language's code page, a CR-only file gets LF lines (PRs #1757, #17037)
---

## How do the importers read a CR-only CSV file?
- `fgetcsv()` splits lines only on LF. The six importers (`import_contacts.php`, `import_email_campaign_profiles.php`, `import_key_codes.php`, `import_products.php`, `import_submitted_forms.php`, `import_users.php`) open the upload with `pg_csv_open()` (`includes/fn/core.php`) instead of `fopen()`.
- An LF or CRLF file comes back as the plain handle. When the first line break in the first 8 KB is a lone CR, the file is copied into a `php://temp` stream with each lone CR turned into LF (a CR at a chunk edge waits for the next byte, so a CRLF is never split). The handle is seekable, so the BOM skip (`fseek()`) still works.
- Returns `false` when the file cannot be opened, or when its copy does not fit the temporary folder (`csv-import-full-temporary-folder.md`).

## How is a UTF-16 file read?
- Excel's "Unicode Text" is UTF-16 LE with an `FF FE` mark, tab separated. `pg_csv_utf16_handle()` runs first: a file starting `FF FE` (not `FF FE 00 00`, UTF-32's mark) or `FE FF` (`pg_csv_utf16_mark_encoding()`) is copied into a `php://temp` stream as UTF-8 without the mark, in 64 KB chunks that never end inside a code unit or a surrogate pair. Line ends and the separator are then found as for any file, so the tab is found.
- Symptom before #17037: the file was read as Windows-1254, headings became `ÿşn\0a\0m\0e\0` ("could not find any valid column names") and each row was followed by a row of one NUL cell.
- A UTF-16 file without a mark is not recognised here (the short link import guesses it from its NUL bytes, `short-link-csv.md`, and shares the mark check).
- After that, `pg_csv_utf8_handle()`: a file that is not UTF-8 is read in the code page of the site's own language ([[text-file-code-pages]]).

## Why not keep auto_detect_line_endings?
- Until #1757 each importer ran `@ini_set('auto_detect_line_endings', true)`. The setting is deprecated since PHP 8.1 and removed in 9.0, though it still works through 8.5. Dropping it alone would have made a CR-only file read as one row on 8.1+; `pg_csv_open()` reads the same rows on every version.

## How is it held?
- `tests/csv_line_endings_test.php`: LF, CRLF and CR files give the same rows, a CR file past the 64 KB copy chunk, a CRLF whose CR ends the 8 KB sample, a missing file; UTF-8, UTF-16 LE and BE files with a mark give the same rows (tab and comma, CRLF and LF), a UTF-16 file past a chunk with surrogate pairs, the UTF-32 mark. The PHPCompatibility baseline holds no `auto_detect_line_endings` entry, so a new `ini_set()` of it fails CI.
