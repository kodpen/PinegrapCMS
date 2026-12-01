---
name: office-cell-edit-package
description: What a workbook cell save writes beside the cells (office_edit.php): formula results worked out or taken out, the sheet's dimension widened and the calculation chain kept true (PR #12625)
---

## Why are formula results worked out or taken out?
- On a sheet the save changed, simple formulas get their result worked out again (`office-sheet-formula-save.md`); every other formula and sheet is stripped:
- LibreOffice trusts a cached result even with `fullCalcOnLoad="1"` but works out a formula that has none; Excel honours the flag. So the save removes the other cached results (`pg_office_xlsx_strip_formula_values()`, `vm` cells kept) and sets `calcPr fullCalcOnLoad="1"`, as openpyxl does. The preview marks such a cell ƒx (`rows[].calc`); readers of cached values (pandas, the importers) see it empty until a spreadsheet saves it.

## Why is the sheet's dimension changed?
- `<dimension ref>` says which range a sheet's cells fill. openpyxl's read-only mode, and so `pandas.read_excel`, reads only inside it.
- `pg_office_xlsx_patch_sheet()` widens it over every cell given a value (`pg_office_xlsx_widen_dimension()`); an emptied cell, a cell inside it, a sheet without one or a ref that is not a range change nothing.
- Before PR #12625 a value typed past the last row or column was saved, shown by Excel and LibreOffice, and missing for pandas.

## Why is the calculation chain changed?
- `xl/calcChain.xml` lists every formula cell. Excel reports a damaged file ("Removed Records: Formula from /xl/calcChain.xml part") when an entry names a cell without a formula.
- A simple formula a person types a value over, or empties with Delete, leaves the chain (`pg_office_xlsx_chain_parts()`, from the `dropped` cells of `pg_office_xlsx_patch_row()`). A formula changed for another one keeps its entry.
- An entry without `i` belongs to the sheet of the one before it, so an entry kept after a dropped one that named the sheet takes `i` itself (as the sheet delete and the row shift write it).
- No entry left: the chain goes, with its workbook relationship and its content type, as a workbook without formulas has none.

## What checks it?
- `tests/office_xlsx_cell_edit_test.php`; a LibreOffice- and an openpyxl-written book saved, read by openpyxl (read-only too) and LibreOffice 24. Not opened in Excel.
