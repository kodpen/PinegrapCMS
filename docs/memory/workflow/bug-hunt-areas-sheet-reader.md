---
name: bug-hunt-areas-sheet-reader
description: Bug hunt of the sheet reader pg_sheet_rows() (2026-12-05, PR #13688): .xls records that looped or filled memory, columns past IV, RSTRING, .xlsx row numbers; what read clean
module: sheet_read
---

## Which area was hunted?
- `includes/fn/sheet_read.php` and `includes/sheet_read_xls.php`: one sheet of an .xlsx, .ods or .xls read a row at a time for the importers and the previews (`platform/sheet-reader.md`). The hunt of 2026-11-20 (`bug-hunt-areas-3.md`, #10537) compared it with PHPExcel on LibreOffice files; this one built damaged and unusual files by hand.

## What did PR #13688 fix?
- .xls: a COLINFO over 65,536 columns, a HYPER link over the whole sheet or a MERGEDCELLS count made the library loop or fill memory (2,000 COLINFO records in 34 KB: 8 s; one link: 512 MB). The reader keeps none of them, so they are passed over (`platform/sheet-reader-differences.md`).
- .xls: a cell past column IV had every row padded to it, and a MULRK whose last column disagreed with its length made the library read cells out of the following bytes (23 KB filled 1 GB). Both refuse the file (`platform/ods-cell-ceiling.md`).
- .xls: an RSTRING cell (rich text of Excel 5/95 and other writers) read empty; PHPExcel and LibreOffice read it.
- .xlsx: a row without its `r` attribute was taken for the one after the last even when its cells said A3, so rows after a gap moved up; it now goes where its first cell's reference puts it, as PHPExcel placed it.
- .xlsx: a row numbered 0, negative or past 16,777,216 refuses the file: `pg_sheet_import_csv()` wrote an empty CSV line for every row of the gap (two billion for a 300-byte file).
- Tests: `tests/sheet_read_xls_test.php`, `tests/sheet_read_test.php`.

## What read clean?
- .ods: repeats and empty runs, both ceilings, merged and covered cells, row and column groups, header rows, text with spaces, tabs, links, notes and comments, zero styles by cell, row and column, dates, times, booleans, errors, the sheet index.
- .xlsx: shared and inline strings, rich runs, booleans, errors, formula text, strict ISO dates, 1904 and early-1900 dates, zero styles, cells out of order, the ZZZ ceiling.
- .xls: SST across CONTINUE, formula results (text after a SHRFMLA or ARRAY record too: the library's UTF-8 default reads it), BOOLERR, dates by format, 1904, the OLE chains.

## What was left, and why?
- An .xlsx has no used-range ceiling: a row at column ZZZ is padded to 18,278 cells, so many such rows still cost time; `ods-cell-ceiling.md` keeps .xlsx unlimited by design, so a limit is a decision, not a fix.
- An .xls with both a Book (BIFF5) and a Workbook stream reads whichever the directory lists last; no such file was at hand.
- `pg_sheet_ods_time_serial('PT')` reads an unset match group (a warning); no writer gives that value.
- A covered .ods cell that keeps its own value is read as a cell; whether PHPExcel read it could not be checked.

Related: docs/memory/workflow/bug-hunt.md, docs/memory/platform/sheet-reader.md, docs/memory/platform/ods-cell-ceiling.md
