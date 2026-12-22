---
name: workflow-table-import-values
description: What a file's values become in a workflow table import: Windows-1254 and UTF-16 CSVs, codes and long figures as text, Turkish ticks, money range, a written no, the CSV formula guard
---

## Which encoding is a CSV read in?
- UTF-8; a value that is not is read as Windows-1254 (ISO-8859-9 where mbstring lacks it), what Turkish Excel writes for "CSV (comma delimited)" (`ws_wtable_import_utf8()`, per cell in `ws_wtable_import_file_table()`). The panel, the API import and the bulk product drafts share the reader.
- A table that cannot be kept between upload and confirmation is refused with "The file could not be read." (`ws_wtable_import_keep_json()`).
- Symptom before PR #10370: `json_encode()` failed on the bytes, an empty temp file was kept, and the upload landed on the import window with no confirmation and no error.
- A CSV starting with a UTF-16 byte order mark (Excel's "Unicode Text", PowerShell, many exporters) is converted whole to a UTF-8 temp copy first (`ws_wtable_import_utf16()`, NULs dropped), then read as any CSV; the copy is deleted. Before the table import hunt its bytes went through the Windows-1254 path: every value held NULs and started with "ÿþ".

## When is a column of figures not guessed as Number?
- When any value is written as a code (`ws_wtable_import_code_like()`): a leading `+`, a leading `0` before a digit, or digits grouped by spaces other than in thousands (`532 123 45 67`; `1 500` is a number). The column stays text, the values as written.
- Symptom before PR #10370: `0532 123 45 67` was stored as 5321234567 and the postal code `06100` as 6100.
- When any value is 10^15 or more (an order, card or package number of 16 digits): the number column refuses it (`out_of_range`) and a float would change its last digits. Before the table import hunt the column was guessed Number and every row was refused.
- Only the guess changes: a column the person makes Number still reads `ws_wtable_import_number()`.

## Which tick words are read?
- Every panel language's (`workflow-table-download-cells.md`), and DOĞRU/YANLIŞ, which Turkish Excel writes for TRUE/FALSE in a CSV (`ws_wtable_import_checkbox()`; `mb_strtolower()` makes YANLIŞ "yanliş", both spellings listed). Before the hunt such a column was guessed Status, and into a checkbox column every row was refused `not_checkbox`.

## What happens to an amount past the money range?
- `ws_wtable_import_cell()` hands an amount of 10^15 minor units or more to the store as the float 1e15, which the cell check refuses `out_of_range`. Before the hunt `(int)` wrapped it: `99999999999999999999 TL` was stored as another, garbage amount.

## Which cells does a file row fill?
- `ws_wtable_import_filled()`: every cell with a value, and an unticked box whose field the file wrote (`no`, `hayır`, `0`); an empty field fills nothing. A keyed import (`workflow-table-key-column.md`) lays these over the matched row, so `Done=no` unticks Done; a row holding only a written no is no empty row. The dry run counts the same way.
- Symptom before PR #10370: the box stayed ticked while the report counted the row as changed.

## Does a downloaded table come back the same?
- Yes, but for what `workflow-table-round-trip.md` lists. `ws_wtable_import_file_table()` runs `pg_csv_formula_unguard()` (`core/csv-formula-guard.md`) on every cell and heading, so text, headings (matched to columns) and text keys read as stored.
- For a workbook too, as Import Products does: a guarded CSV saved as .xlsx keeps the apostrophe. A note's table has no guard and is read as written.
- A text typed as `'+1` loses its apostrophe on import, as in every importer; `'tis` and `''+1` keep theirs.
- Symptom before the fix (#17663): a phone came back as `'+90 532…`, the heading `'-Note` matched no column, a keyed row was added again.

## Tests
- `tests/workspace_wtable_import_test.php`: `_file_table`, `_guess`, `_filled`; `tests/workspace_wtable_import_values_test.php`: UTF-16, large figures, Turkish ticks, money range, a download read back (CSV and .xlsx).
