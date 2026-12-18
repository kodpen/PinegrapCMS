---
name: office-docx-table-hunt
description: Bug hunt of Word table rows and columns put in or deleted in the file (office_docx_table.php, 2026-12-18, #16343): what was fixed, what read clean, what was left
module: office_docx_table
---

## What was looked at?
- `includes/fn/office_docx_table.php` through `pg_office_docx_save()` (the File Manager's file window and a channel's preview), with small .docx fixtures in `tests/office_docx_table_test.php`: header rows, a table inside a cell, bookmarks in deleted rows, unwritten widths.

## What was fixed?
- A row put in above a header row, or between two header rows, lost the "Repeat as header row" mark, so the header rows under it stopped repeating on each page: `office-docx-tables.md`.
- A grid column or cell without a written width was given `w="0"` when a column was put in beside it or deleted next to it: `office-docx-tables.md`.
- A delete refused because a bookmark would lose one end named the first row or column deleted in the save, not the one holding that end; it now names the row, column or table that holds it.

## What read clean?
- Merged and uneven cells (`gridSpan`, `vMerge`, `hMerge`, `gridBefore`/`gridAfter`, a row of another cell count) refuse row and column changes; the whole table may still go (`office-docx-table-refusals.md`).
- The last row or column deleted takes the table with it; no empty `w:tbl` is written. A deleted nested table leaves its cell's closing paragraph.
- A table inside a cell: its rows and columns change alone, the outer table's column insert copies only the cell's first paragraph, a column delete takes the nested table after the same refusals.
- Tracked changes, comments, notes, fields, pictures and content controls in what goes are refused; bookmark and permission ranges never lose one end; column ranges move with their columns.
- The 20 by 10 new-table limit and the 63-column limit are checked on the server; text goes in as DOM text with control characters cleaned; every refusal message goes through `lang()`.
- Two saves at once: the per-file lock and the version check (`pg_office_save_package()`) refuse the later one with "changed".

## What was left?
- A width written in percent (`tcW` type `pct`) is not shared when a column is put in, so the table grows by one column's share. Word recalculates an autofit table; left as it is.
- Text, a new paragraph or a new table asked after a paragraph in a row the same save deletes goes with the row, and the save reports success. The page refuses it before it is sent (`office-docx-table-bar.md`).

Related: docs/memory/platform/office-docx-tables.md, docs/memory/platform/office-docx-table-refusals.md, docs/memory/platform/office-documents-hunt.md
