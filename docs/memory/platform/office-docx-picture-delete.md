---
name: office-docx-picture-delete
description: Which .docx paragraphs holding pictures may be deleted (pg_office_docx_picture_drawings()): plain pictures yes, other drawings keep their paragraph
module: office_docx_picture
---

## Which picture paragraphs can be deleted?
- A paragraph whose drawings are all plain pictures (`w:drawing` in a run, one `pic:pic` in its graphic, no text box) is deleted like a paragraph of text, if nothing else keeps it (a field, a comment, the last of a cell, a section break...). Its part and relationship stay in the package.
- `delete_picture` / `keep_picture` now mean a drawing of another kind (text box, chart, shape), a legacy VML picture (`pict`) or an embedded object: "holds a drawing, a text box or an embedded object".
- Deleting a table holding a picture is still `table_delete` (`office-docx-tables.md`).
- Tested in `tests/office_docx_picture_test.php` (plain drawings, locks, a delete read back).

Related: docs/memory/platform/office-docx-pictures.md, docs/memory/platform/office-docx-add-delete.md
