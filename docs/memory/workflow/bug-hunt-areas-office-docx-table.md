---
name: bug-hunt-areas-office-docx-table
description: Bug hunt of Word tables put in, and rows and columns put in or deleted (2026-12-06, office_docx_table.php): what was fixed, what read clean, what was left
module: office_docx_table
---

## Which area and files?
- Word tables in the file window and a channel's preview: a table put in after a paragraph, rows and columns put in or deleted beside a named cell, merged or uneven tables, tables in content controls or with tracked changes, and how the entries reach `pg_office_docx_save()`.
- Code: `includes/fn/office_docx_table.php`, the two calls in `office_edit.php`; tests in `tests/office_docx_table_test.php`. Hunted in PR #14047, after the first hunt of #13693 (`bug-hunt-areas-docx-tables.md`). `pg_office_view.js` was read, not changed.

## What was fixed?
- A table or picture after the last paragraph of a section took that section's width, though it lands in the next one: after a landscape section it was landscape-wide on a portrait page (`office-docx-text-width.md`).
- Each table entry counted its cells' paragraphs from zero, so a save of many tables passed the 2,000 paragraphs a save may hold many times over. The count is now the save's own.
- A table after a right-to-left paragraph ran left to right; it now gets `bidiVisual` and its cells' paragraphs `bidi`.
- A column bookmark or editing permission (`colFirst`/`colLast`) kept its numbers when a column was put in or deleted before it: in a protected document the next column became the editable one. The numbers now move; the only column such a range covers is not deleted (`table_delete`).

## What read clean?
- The entries' checks, the new table's XML and style choice, widths of columns put in and deleted (also several at once), the order of several rows or columns from one cell, the merged, uneven and locked refusals, the delete checks and range ends, a paragraph after each new table.

## What was left?
- A row put in before a header row (`tblHeader`) is no header row, so the header no longer repeats on later pages; the header mark's drop is the documented design.
- A table's cell width given in `pct` or `auto` gives a nested table 4000 twips, not the grid column's width.
- A table put in before a file table the same save deletes keeps the empty paragraph that kept them apart.
- Not opened in Word or LibreOffice.

Related: docs/memory/platform/office-docx-tables.md, docs/memory/workflow/bug-hunt-areas-docx-tables.md, docs/memory/workflow/bug-hunt.md
