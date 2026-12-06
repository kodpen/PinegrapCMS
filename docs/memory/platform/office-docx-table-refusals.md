---
name: office-docx-table-refusals
description: What a Word table change is refused with (office_docx_table.php): table_merged, table_locked, table_delete, table_wide, add_locked, and why
module: office_docx_table
---

## What is refused, and why?
- `table_merged`: a row or column change in a table with `gridSpan` over 1, `vMerge`, `hMerge`, `gridBefore`/`gridAfter` or rows of another cell count than its grid: its rows and columns are not the same cells end to end. Deleting such a table whole is allowed.
- `table_locked`: a tracked change anywhere in the table (`ins`, `del`, `cellIns`, `cellMerge`, `*Change`), a row or cell wrapped in a content control or custom XML, or the named paragraph in a content control or text box.
- `table_delete`: what would go holds a picture, field, comment, note, content control, tracked change or section break, or one end of a bookmark or permission range whose other end stays, or is the only column such a range covers.
- `table_wide`: past Word's 63 columns. A table after a paragraph where none may be added: `add_locked`.

Related: docs/memory/platform/office-docx-tables.md, docs/memory/platform/office-docx-table-bar.md
