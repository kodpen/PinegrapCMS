---
name: office-docx-tables
description: Word tables put in after a paragraph, rows and columns put in or deleted, a table deleted (office_docx_table.php, DA4): the save entries, the new table's look and widths, the refusals
module: office_docx_table
---

## Which save entries change tables?
- In a save's `paragraphs` list (`office-docx-add-delete.md`): `{after: p, table: {rows, columns, cells?}}` puts a new table after paragraph p, 1 to 20 rows by 1 to 10 columns (`table_size`). Several entries after the same p (paragraphs and tables) read in the order listed.
- `{cell: p, table: action, cells?}` changes the table paragraph p is in (the nearest cell): `row_before`, `row_after`, `column_before`, `column_after`, `row_delete`, `column_delete`, `delete` (the whole table). p outside a table: `table_missing`.
- `cells`: a new table's rows of cells; a new row's cells by column; a new column's cells by row (the table as it stands then). A cell is a text or a list of paragraph entries `{text, format, align, kind}` as an added paragraph takes them; a cell not given stays one empty paragraph.
- Cell paragraphs count against the save's 2,000 (an empty new cell as one, #14047).

## In what order does a save write them?
- Texts, formats, alignments, then added paragraphs and tables (a paragraph is put after each new table that a paragraph does not already follow: a cell and the body end with one, and two tables side by side read as one; a paragraph the save deletes does not count, #13693), then table changes in the order listed (rows and columns put in first, then rows, columns and tables deleted), then paragraph deletes (one already gone with its row is passed over), then kinds.
- Several `row_after` from one cell read in the order listed; so do `column_after`. A table left with no row or no column is deleted whole.

## What does a new table look like?
- The document's "Table Grid" table style (found by its name in styles.xml) when it has one, else the style of the document's first styled table (never the default "Normal Table"), with Word's look (header row, first column, banded rows); with no such style, thin single borders (`sz` 4, `auto`) of its own. Strict documents get `start`/`end` borders.
- `tblW` auto; the columns share the text's width (`office-docx-text-width.md`). Each cell `tcW` in twips and one plain empty paragraph.
- A cell's further paragraphs copy its paragraph as made, not the one before's alignment (#13693).
- After a `bidi` paragraph: `bidiVisual`, cell paragraphs `bidi` (#14047).
- A main part without the `w:` prefix: written under `w:` or `w2:` (`office-docx-default-namespace.md`, PR #16865).

## How do a new row and column look?
- A row copies the row it is put beside: its row properties less `cnfStyle`, each cell's properties and its first paragraph's kind (`pg_office_docx_paragraph_new()`).
- "Repeat as header row" (`tblHeader`) is kept only when the row after the new one has it (put in above or among the header rows): Word repeats only marked rows from the top, so an unmarked one stopped those under it repeating (#16343).
- A column copies the cell of each row it is put beside and halves that column's width with it; a deleted column's width goes to the column before (the next for the first), so the table keeps its width. A width not written (`gridCol`/`tcW` without `w`) stays so; it was set to 0 (#16343).
- A column bookmark or permission (`colFirst`/`colLast`) moves with its columns (#14047).

## What is refused, and why?
- The refusal codes and their reasons: `office-docx-table-refusals.md`.

## What was checked?
- `tests/office_docx_table_test.php`: entries, XML, widths, style, refusals, saves read back, each refusal leaving the file as it was. Not opened in Word. The bar's Table button, its grid and the row and column buttons: `office-docx-table-bar.md`.

Related: docs/memory/platform/office-docx-table-refusals.md, docs/memory/platform/office-docx-text-width.md, docs/memory/platform/office-docx-add-delete.md, docs/memory/platform/office-docx-page.md
