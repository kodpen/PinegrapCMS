---
name: bug-hunt-areas-sheet-import
description: Bug hunt of the spreadsheet import door pg_sheet_import_upload() (2026-12-05, PR #13740): the CSV it writes, the sheet question, the kept workbook; what was fixed, what read clean, what was left
module: sheet_import
---

## Which area was hunted?
- `includes/fn/sheet_import.php`: a workbook upload turned into the CSV the importers read, the "Sheet to import" question, the kept workbook and its clean-up (`platform/sheet-import-upload.md`, `platform/sheet-import-door-safety.md`). The reader itself was hunted in #13688 (`bug-hunt-areas-sheet-reader.md`) and left alone.

## What did PR #13740 fix?
- A CSV write the disk did not take whole (full disk, quota) went unnoticed: the importer read the rows written so far as the whole sheet and imported part of it without a word. Now the file is emptied and refused ("The file could not be read."). Test: `tests/sheet_import_csv_test.php`.

## What read clean?
- The CSV: header found on the first row with text, rows padded to its width, gaps as blank lines, all-empty rows (the reader gives none), backslashes and quotes, the separator against every importer's guess (`pg_csv_separator()` and the ERP guess leave quoted headings out).
- The question: hidden fields at any depth, token and screen checks, a spent or old token, the product and bank imports' two calls.
- Clean-up: the kept workbook removed at the answer's end, by session age and by file age; the made CSV removed at shutdown; the bank and product imports read the kept file in the same request; the ERP accounts import copies the bytes to its own store before the redirect.
- Sheet names counted as each reader counts them (.xlsx worksheets only, .ods tables with subtrees skipped, .xls BOUNDSHEETs by their own BOF).

## What was left, and why?
- The key code import's separator guess (`pg_key_code_import_separator()`) counts inside quotes: a heading holding more semicolons than the row has columns would split wrong. Its headings are fixed names, so no field file does it.
- Short Links (5 MB) and Import Tracking Numbers (1 MB) check their limit on the CSV made from a workbook, which is several times the .xlsx's size; the limit bounds the work, so a change is a product question.
- `tempnam(sys_get_temp_dir())` makes the CSV; a host whose `open_basedir` leaves the system temp folder out would refuse every workbook. No such host was reported.
- A double click on Continue: the second post finds the token spent and shows "The upload has expired. Start again." beside the first import's result.

Related: docs/memory/workflow/bug-hunt.md, docs/memory/platform/sheet-import-upload.md, docs/memory/platform/sheet-import-door-safety.md
