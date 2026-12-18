---
name: office-sheets-hunt
description: Bug hunt of adding, renaming, deleting and moving an .xlsx sheet (office_sheets.php through pg_office_xlsx_save(), 2026-12-18, PR #16388): what was fixed, what read clean, what was left
module: office_sheets
---

## What was hunted?
- `includes/fn/office_sheets.php` as the file window and a channel's preview use it through `pg_office_xlsx_save()`: Add, Rename, Delete and Move of a sheet, and their refusals. Files made by openpyxl, by LibreOffice (a round trip) and the test fixtures; every saved file read back with LibreOffice.

## What was fixed?
- Rename left links stale and Delete took a sheet that was still pointed to, when the pointer was not a formula: a hyperlink kept as a relationship (`Target="#'Sheet'!A1"`, how openpyxl and pandas write every cell link and Excel a link on a shape or picture), a shape's text linked to a cell (`textlink`) and a form control's cells (`fmlaLink`, `fmlaRange`, `ctrlProps`). The walk now reads the relationships of sheets and drawings, drawings and form controls (`pg_office_sheets_rels_links()`).
- Seen by: Rename the sheet a contents sheet links to in an openpyxl workbook; the link opened the old name. Delete it; it went, and the link pointed to nothing.
- The Delete refusal names a link among what points to the sheet.

## What read clean?
- Names with spaces, apostrophes, double quotes, `&` and Turkish letters (İlk Ay, Ali's, Veli & Co): formulas, defined names, chart series and link locations, read back by LibreOffice with the same results. Names that read as a cell or a truth value (Q1, TRUE) are quoted.
- Several changes in one save (add, rename, move); a case-only rename; a quoted 3-D span renamed at one end; Move refused for 3-D references in files from openpyxl and LibreOffice.
- Delete: hidden and active sheets (the next visible one opens and is selected), print areas and filter names following their sheets, chart sheets refused, sheets with a chart refused, the calculation chain's `i` read as the sheet id.
- The structure-protected refusal for all four changes, and `sheets_edit.why` = protected in the preview.

## What was left, and why?
- VML form controls (`<x:FmlaLink>` in `vmlDrawing*.vml`) are not renamed: Excel's VML is often not well-formed XML, and Excel 2010 and later read the `ctrlProps` part, which is renamed.
- Sheet names with combining marks (Thai, Hindi) written bare in a formula are not matched as one name; the names this product's users write are composed letters.
- A workbook writing `r:id`, `sheetId` or `Id` in single quotes: Add and Delete read only double-quoted ids. No spreadsheet program writing so was found.
- A name's length is counted in characters, not in UTF-16 units: a name with emoji can pass 31 in Excel's count.
