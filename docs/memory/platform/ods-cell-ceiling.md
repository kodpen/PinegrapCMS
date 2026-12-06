---
name: ods-cell-ceiling
description: The .ods cell and used-range ceilings of the importers' sheet reader (PG_SHEET_ODS_MAX_CELLS, PG_SHEET_ODS_MAX_RANGE): repeated rows/columns counted, empty runs stepped over, "The file is too large."
module: sheet_read
---

## What was wrong?
- PHPExcel's .ods reader (removed in #10528) made a cell for every repeat of `table:number-rows-repeated` × `table:number-columns-repeated` and every cell a merged range covers, and walked an empty run one column at a time. A 745-byte .ods filled 128 MB in 15 s; an empty run of 2e9 columns spun for minutes; one value in the far corner made both importers walk 1.7e10 empty cells. PR #803 gave the library a cell ceiling; the sheet reader keeps the same limits.

## What does the sheet reader do? (`includes/fn/sheet_read.php`)
- `content.xml` may declare at most `PG_SHEET_ODS_MAX_PART` (8 MB) and is streamed node by node (`zip-entry-declared-size.md`).
- Value cells are counted with every repeat of a repeated row or column; past `PG_SHEET_ODS_MAX_CELLS` (the part ceiling / 64 = 131,072) the walk ends with `large`.
- The first sheet's used range (last data row × last data column) may span at most `PG_SHEET_ODS_MAX_RANGE` (1,048,576), as both importers square their rows to the widest; past it, `large`.
- An empty run (no value) moves the column in one step: LibreOffice's runs that fill each row to column 16,384 cost nothing.
- A merged range makes no cells: its value stands in its first cell, so a span of 0, a negative one or one past ZZZ reads the one value. Other sheets are not read.
- Both importers show `large` as "The file is too large." and drop the rows read (`product-import-sheets.md`, `erp/erp-bank-statements.md`).

## Which honest files does it refuse?
- None of LibreOffice's usual shapes: row-filling empty runs, the trailing repeated empty row, identical rows and cells written as repeats, merged titles.
- Refused: more than 131,072 value cells (8 MB of `content.xml` holding mostly repeated values; LibreOffice writes 90–150 bytes a cell), or a used range past 1,048,576 cells (a stray value in column 350 of a 3,000-line sheet).

## What about .xlsx and .xls?
- No cell count or used range. A .xlsx cell past column ZZZ (`PG_SHEET_MAX_COLUMNS`) or a row numbered below 1 or past 16,777,216 (`PG_SHEET_MAX_ROWS`, #13688) refuses the file with `read`: an importer wrote an empty CSV line for every row of the gap.
- An .xls cell past column IV, or a MULRK whose last column disagrees with its length, refuses the file (`read`, #13688): a 23 KB file had filled 1 GB. A BIFF sheet's rows stop at 65,536 by the record format.

## Where are the tests?
- `tests/ods_cell_ceiling_test.php` (both importers on honest and expanding files), `tests/sheet_read_test.php` (the reader's own ceilings), `tests/zip_entry_contents_test.php` (the part ceiling).

## What else reads an .ods through it?
- The .ods preview, with the same ceilings on the rows it shows (`office-ods-preview.md`).
