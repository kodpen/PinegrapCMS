---
name: bug-hunt-areas-api-office-files
description: Bug hunt of the Workspace API's Office file routes (includes/workspace/api_office_files.php, PR #14450): the four faults fixed, what read clean, what was left
---

## What did the hunt read?
- `includes/workspace/api_office_files.php` (the read, the edited copy, the save in place, the .xls copy, a new workbook or document) with `tests/workspace_office_file_api_test.php` and `tests/workspace_office_file_write_api_test.php`, against the panel's `ws_file_office`, `ws_file_office_save`, `ws_file_office_copy`, `ws_file_office_new` and the savers' input checks (`pg_office_xlsx_save_steps()`, `pg_office_docx_change_parts()`).

## What was fixed? (PR #14450)
- A cell the editor does not write (`ZZZZ1`, `A0`, `A1:B2`, a column past GR) answered 500 "The file could not be saved.": the saver's refusal of input reads as its failure. `ws_api_office_cell_changes()` refuses it as "Change N of M".
- Paragraph changes the saver misread: `{p}` alone or with `delete: false` emptied the paragraph, `delete: "false"` deleted it, `{after, delete: true}` added an empty one; a kind or alignment it does not know answered 500. `ws_api_office_paragraph_changes()` refuses them by their place.
- A Word table cell's paragraphs ran together as one word ("Ad"+"Soyad" read "AdSoyad"), and a table inside a cell had its rows listed again as rows of the outer table. Now lines of the cell, its inner rows read inside it (`ws_api_office_table_rows()`).
- A picture in a heading or a list item was left out of a document's read; it is listed before its block, as one in a paragraph was.

## What read clean?
- The range parser and its 422 before the read, the sheet chosen by name or first shown, the cell cut at 5000, the slides without picture bytes, the version checked (409) before the file is opened, the dry run stopping after the upload, send and reply checks, the own-words gate of the save in place, the .xls copy and the new file's kinds.

## What was left?
- A picture inside a table cell is not listed (the cell's text only); a paragraph's leading spaces are trimmed in the read.
- A chart sheet first among the shown sheets is the default sheet of a read and an edit, with no cells.

Related: docs/memory/api/workspace-office-file-api.md, docs/memory/api/workspace-office-file-writes-api.md, docs/memory/workflow/bug-hunt.md
