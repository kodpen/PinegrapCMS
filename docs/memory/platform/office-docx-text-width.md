---
name: office-docx-text-width
description: How wide the text is where a new Word table or picture goes (pg_office_docx_table_text_width()): the section's page, a column of a section set in columns, a cell
module: office_docx_table
---

## How wide is the text after a paragraph?
- In the body: the page width (`pgSz`) less the side margins (`pgMar` left/start, right/end, 1440 each when not written) and the gutter, of the paragraph's own section: the paragraph itself or the next one holding a section break, else the body's own `sectPr`.
- After a paragraph ending a section that is the ending section: what is added there stays in it, the break moving after it (`office-docx-add-delete.md`, #14872). #14047 had taken the next section, as the break then stayed on the paragraph. 9026 twips when the size or margins are missing or leave under 1000.
- In a section set in columns (`cols` num 2 or more): one column; the narrowest of columns given their own widths (`equalWidth` off), else an equal share less the space between them (`space`, Word's 720 when not written). Before #13693 the whole page width: a table or picture ran over the next column.
- In a table cell: the cell's `tcW` in twips less 216 (Word's cell margins), from 433 twips up; 4000 when the width is not in twips (pct, auto) or smaller. Before #13693 a cell under 1000 twips also gave 4000.

## Who uses it?
- The section is found by `pg_office_docx_paragraph_section()`, which the picture's text height (`office-docx-pictures.md`) shares.
- A new table's columns share it (`office-docx-tables.md`); a picture wider than it is made that wide (`office-docx-pictures.md`).
- Tested in `tests/office_docx_table_test.php` (width tests).

Related: docs/memory/platform/office-docx-tables.md, docs/memory/platform/office-docx-pictures.md
