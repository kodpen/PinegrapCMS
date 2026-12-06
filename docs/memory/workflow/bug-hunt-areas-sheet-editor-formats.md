---
name: bug-hunt-areas-sheet-editor-formats
description: Bug hunt of the sheet editor's formats, widths and heights, paste, fill and Undo (2026-12-04, PR #13338): what was fixed, what read clean, what was left
---

## Which area and files?
- The sheet editor after plans office-sheet-steady (OF1-OF5) and office-sheet-abilities (SA1-SA6): `includes/fn/office_format.php`, `office_size.php`, `office_shift.php`, the change-list order in `office_edit.php` and `office.php`, Undo, paste and fill in `assets/js/pg_office_view.js`.
- Hunted in PR #13338 `[iş] Bug hunt: sheet editor formats, sizes, clipboard, fill and undo`.

## What was fixed?
- A change that took the waiting list past one save's 100 steps or 5000 entries was kept, and Save then refused every change until enough was undone (formats and typed cells taking turns reach 100 steps quickly). Now it is not made and the status line says to save first (`platform/office-save-list.md`).
- Column width or Row height typed as 0.004 was kept as 0: the column was drawn with no width and the save refused every change (`platform/office-sheet-sizes-grid.md`).

## What read clean?
- The style writer: copies reused when equal (fonts, fills, borders, cell formats), font parts in Excel's order, the money code with any symbol (quotes and backslashes taken out, none for an empty symbol), numFmts made when missing.
- Width splits of a `<col>` run, a column no entry names, taking a width off; height on a missing row; Freeze on and off with views, panes and selections.
- Insert and delete against formats, widths, heights and typed cells in the grid's twin (`listBook()`), the server's span moves, one save with several steps written in a copy (nothing written when one step is refused).
- Clipboard text with tabs, quotes, line breaks and CRLF; paste past the grid refused; fill down from the row above; clear; Undo copies of the list.

## What was left?
- Freeze top row offered on a workbook whose windows are locked, then the save refused whole (#13339): fixed after the hunt, `platform/office-sheet-freeze-locked-windows.md`.
- Text starting with "=" that is not a simple formula is refused when typed but kept as text when pasted or filled; stored as text, nothing breaks.

Related: docs/memory/workflow/bug-hunt.md, docs/memory/platform/office-overview.md
