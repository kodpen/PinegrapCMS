---
name: office-empty-sheet-document
description: An empty sheet (<sheetData/>) and a .docx with no paragraph in the file window (#15036): the sheet drawn as the New Spreadsheet grid, the document offered a first paragraph before w:sectPr
module: office_new, office_docx_paragraphs
---

## What did a person see?
- Issue #15036 (2026.11.0): an Excel workbook with a blank sheet (Excel writes `<sheetData/>`, openpyxl `<sheetData></sheetData>`) or a Word file whose body holds only `w:sectPr` (python-docx's empty template) opened in the File Manager's file window with "The sheet is empty." and nothing to type into; the document also had no format bar.
- Architect (2026-12-12): a bug, not a new ability. Nothing else is added (`office-direction.md`): no menu, no format.

## How is an empty sheet drawn now?
- `pg_office_xlsx_read()` with edit: a sheet with no rows, read whole, whose cells may change (`edit.ok`) is sent with `pg_office_new_grid_rows()`, the New Spreadsheet grid A1:J30 of empty cells (`office-new-files.md`). Its edit info is read to row 30, so a protected sheet's rules hold as on any sheet.
- A sheet added in the window and saved reads back the same way (it had been empty rows), as the window draws an added sheet before the save (`newSheet()` in `pg_office_view.js`).
- Without edit (Quick Look, side panel, a read-only person) the note "The sheet is empty." stays.
- The save needed nothing: `pg_office_xlsx_patch_sheet()` opens a self-closed `<sheetData/>` and makes a typed cell's row where its number puts it; the dimension is widened.

## How does a document with no paragraph get one?
- `pg_office_docx_first_paragraph()` (office_docx_paragraphs.php): a body with no `w:p` anywhere (a table's cells hold one, so a table body is left alone) gets an empty `w:p` before its last child `w:sectPr`, or at its end; same namespace and prefix (strict documents too).
- Called by the reader with edit (the paragraph is drawn as position 0, so the bar and Enter work) and by `pg_office_docx_save_parts()` before it numbers paragraphs, so positions match. The file gets it only with a save; reading changes nothing.
- The channel API's document read (`api_office_files.php`, read with edit) therefore lists one empty paragraph for such a file.

## How is it tested?
- `tests/office_empty_test.php`: the grid, both sheetData spellings typed into and read back, the note kept without edit, a protected empty sheet, the first paragraph's place, a document typed into with a paragraph added after it, both before `w:sectPr`. `tests/office_sheets_test.php` reads an added sheet back as the grid.
