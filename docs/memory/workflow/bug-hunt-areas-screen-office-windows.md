---
name: bug-hunt-areas-screen-office-windows
description: Screen hunt of the sheet editor's and the document editor's body and bars in the file windows (2026-12-08, PR #14396): five faults fixed, issue #14399, what read clean, the states opened on a sandbox
---

## Which area and files?
- `screen-office-windows` of `bug-hunt-areas-11.md`: a workbook and a document opened for editing in the File Manager's file window (`view_folders.php`) and a channel's preview window (`previewFile()` in workspace.js). The formulas were hunted in #13338 and left alone.
- Files changed: `assets/js/pg_office_view.js`, `assets/css/backend.src.css`, `includes/fn/office.php`. workspace.js was held by an open PR and not touched.

## What was fixed?
- On a 390 px phone the line under the grid ran past the editor's box when a refused formula listed the functions, its end cut, and the help left the grid two rows: it stops at about four lines and scrolls (`platform/office-window-room.md`).
- The sheet editor's menus drew each glyph against its words: the items keep a gap (`platform/office-sheet-head-menu.md`).
- The document bar's Justify read "Yatay Hizalama" in Turkish (the designer's flex key): own key `Justify text` (`platform/office-docx-bar-look.md`).
- The row-number column took a share of the stretched grid, half of it on a sheet of one column: as wide as its numbers.
- A channel's preview window opened with focus in the find box or the document's Size select, where the first key typed changed the size: the grid's first cell or the typed page takes it (`platform/office-window-room.md`).

## What became an issue?
- #14399: Create pressed while the New Document name window is still opening leaves it open under the file window; it comes back on close, and the "created as" notice is drawn dimmed inside it. A shared dialog helper, outside the area.

## What read clean?
- Both windows at 1440 and 390 px, light and dark: a new empty workbook and document, a workbook of 60 rows with a frozen row, a merged range, wrapped text, formulas without a stored result (ƒx, decided), 13 sheets with names of 45 characters, a protected sheet, a document with a heading, a list and an eight-column table.
- Head menu, tab menu with Rename, Move and Delete, Rename's field, sort and filter, Column width…, Fill, Text colour, Borders, Functions, find with no match, the link, table and picture windows, the table tools, closing with changes, a save answered 500 (the head says "Could not save", the message under the fields).
- No error in the console on any of them.

## What was left?
- A column with no width of its own takes its widest text (decided, `platform/office-sheet-sizes-grid.md`).
- On a failed save in the File Manager the message stands under "File details", below the editor; the head's state says it at once.

Related: docs/memory/workflow/bug-hunt.md, docs/memory/workflow/bug-hunt-areas-11.md, docs/memory/platform/office-window-room.md
