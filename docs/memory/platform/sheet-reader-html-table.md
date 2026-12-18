---
name: sheet-reader-html-table
description: The importers' sheet reader takes a workbook-named file that is an HTML table (a bank's ".xls" statement): when, rows and cells, character set, safety and limits, what stays out
module: sheet_read
---

## Do the importers read an HTML table saved as .xls?
- Architect (2026-12-18, agent channel message 3614): yes, as one small step. A bank's "export to Excel" is often an HTML table under the name `.xls`; it was refused with "The file could not be read." and had to be saved again in Excel.
- No library: PHP's own DOM reads it, inside the scope of `office-files-scope.md` and the architect's line of 2026-11-19 in `sheet-reader.md` (banks' formats are kept).
- Found by the hunt of the sheet reader (#16359), which left it as a feature.

## When and how is it read?
- Only a file an importer already accepts by its name (`.xls`, `.xlsx` and the like) whose content is HTML: the kind read from the first bytes is `html`. A file named `.html` is not accepted.
- Rows in the document's order: every `tr` that holds no other `tr`. Cells are `td` and `th`; a `colspan` leaves gaps.
- A cell is the text the bank wrote (type `s`): the importer reads dates and amounts as it does on the CSV path. The bank import cuts the title block as before (`erp/erp-bank-statements.md`).
- Character set: the BOM, then the `meta`; with neither, UTF-8 when the bytes are valid UTF-8, else Windows-1254.

## Which safety rules and limits hold?
- The file is read as data only: never shown as HTML, nothing fetched from the network (`LIBXML_NONET`).
- The 8 MB DOM ceiling (`office-dom-ceiling.md`) and the .ods cell ceiling (`ods-cell-ceiling.md`); a file over them is "The file is too large.".

## What stays out?
- The file preview: the .xls preview stays as it is.
- Excel 2003 XML (SpreadsheetML): another reader; a worker that meets one notes it for the architect.
- Not in the code on 2026-12-18; given out as one step after #16359, red test first, a bank statement fixture in Windows-1254 and UTF-8 giving the same rows as its .xlsx. Its PR writes the reader into `sheet-reader.md` and removes this line.

Related: docs/memory/platform/sheet-reader.md, docs/memory/erp/erp-bank-statements.md, docs/memory/platform/sheet-import-door-safety.md, docs/memory/platform/office-files-scope.md, docs/memory/platform/sheet-import-upload.md
