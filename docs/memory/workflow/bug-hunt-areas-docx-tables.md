---
name: bug-hunt-areas-docx-tables
description: Bug hunt of Word tables in the file window (2026-12-05): a table put in, rows and columns put in or deleted (office_docx_table.php); what was fixed, what read clean, what was left
module: office_docx_table
---

## Which area and files?
- A .docx opened in the file window: Table on the document bar, Insert or Delete row, column and table, and the save that writes them: `includes/fn/office_docx_table.php`, `tests/office_docx_table_test.php`. Hunted in PR #13693.

## What was fixed?
- A new cell's second paragraph saved with the first one's alignment: it was made from the first after that one was aligned; it now copies the cell's paragraph as made.
- A table or picture in a section of two or three text columns was made page-wide and ran over the next column; the width is now one column (`office-docx-tables.md`).
- A table or picture in a cell under 1000 twips was made 4000 twips wide; the cell's own width now counts down to 433.
- A new table before a paragraph deleted in the same save, with a table of the file after it: the save was refused ("only paragraph between two tables"); a deleted paragraph no longer counts as the one closing the new table.

## What read clean?
- Saves of python-docx and LibreOffice tables (row after, column after, column delete, a new table at the body's end) read back by python-docx: widths kept, cells in place.
- The entries' checks, the refusals (merged, locked, wide, delete), the order of several rows or columns after one cell, rows and columns deleted together, a table left with no row or column going whole, bookmark ends, the page's `tableEntries()` order against the writer's.

## What was left?
- A table or picture put in after a middle list item is drawn after the list but saved inside it (page script, #13698).

Related: docs/memory/platform/office-docx-tables.md, docs/memory/platform/office-docx-table-bar.md, docs/memory/workflow/bug-hunt.md
