---
name: office-new-files
description: New spreadsheet and New document (OE5, PR #11119): the File Manager's New menu makes an empty .xlsx or .docx, a channel's "Add a table" window an empty .xlsx, opened for editing
module: office_new
---

## Where are they offered?
- File Manager, the New menu under New File: "New Spreadsheet" and "New Document" (`data-office-new` xlsx / docx in `view_folders.php`; rows and notice: `ui/explorer-new-menu.md`). Shown and greyed exactly as New File (`newActions().file`); not in the store, the backups or the short links.
- The right-click menu's New submenu holds the same two after New File (`new_spreadsheet_link`, `new_document_link`), greyed as New File is.
- A channel: only the workbook, Insert's "Add a table" › "Excel file" (`workspace/channel-table-window.md`), for who may post, not in a discussion, an earlier era or a direct message, with `CFG.office`. A Word file: the note window's "Send as Word".
- Owner (2026-12-04, `workflow/decisions-made-workspace-56.md`): the paperclip holds files only; its New spreadsheet and New document went (OT4). `ws_file_office_new` still takes `docx`, unused by the panel.

## What does each door do?
- File Manager: the name window asks the name first (`ui/explorer-new-file-name.md`, #12606), then `explorer_create_office` (folder_id, kind, name) → `pg_explorer_handle_create_office()` in `includes/explorer/handle_items.php`. Same rule as New File: a folder the person may edit, outside the recycle bin.
- A taken name is refused, not numbered; without `name` it is "New spreadsheet.xlsx" / "New document.docx" in the person's language, numbered by `get_unique_name()`. The screen reloads and opens the file window (`openFileEditor()`). Undo bins it. Marks the page cache dirty.
- Channel: `ws_file_office_new` (channel_id, kind), `newOfficeFile('xlsx')` in workspace.js, posts the file as the person's message through `ws_message_send_file_bytes()` (the upload checks of any file) and answers the message; the screen opens it in the preview window (`previewFile()`), where Save puts the edited file in its place as for any own file.
- Any other kind: "Only a spreadsheet or a document is made here."

## What is written?
- `includes/fn/office_new.php`: `pg_office_new_name()`, `pg_office_new_write()`, `pg_office_new_bytes()`, `pg_docx_write_blank()`. No library.
- Workbook: the shared writer `pg_xlsx_write_book()`, one sheet "Sheet1" (Turkish "Sayfa1"), a grid A1:J30 (`PG_OFFICE_NEW_ROWS`, `PG_OFFICE_NEW_COLUMNS`) of cells that are there and hold nothing (`pg_xlsx_typed_cell()` with `t` blank gives `<c r="A1"/>`).
- Why the grid: Excel and LibreOffice open the file with the same 30 rows typed into; the head menus add rows and columns past it. Any empty sheet read for editing is now drawn with this grid too (`pg_office_new_grid_rows()`, `office-empty-sheet-document.md`).
- Document: [Content_Types], `_rels`, `word/document.xml` with one empty paragraph and an A4 page (2.5 cm margins), `styles.xml` (Normal, Calibri 11) and `settings.xml` (compatibility mode 15, no protection). Its paragraph is typed into at once; more paragraphs wait for OD3.

## Why does pg_office_new_bytes() write beside its tempnam() file?
- It keeps the `tempnam()` file until the end and writes the archive to `<name>.xlsx` / `<name>.docx` beside it, deleting both afterwards (PR fixing #12095).
- Before, it deleted the reserved file and wrote to that path: on Windows `tempnam()` could hand the name out again to `pg_xlsx_write_book()`'s sheet file and `ZipArchive::close()` failed (about 1 in 50 calls gave '').

## How is it tested?
- `tests/office_new_test.php`: names, the blank cell, both files read back as editable, a first edit saved and read back, the doors, 40 calls of each kind all zips with no temporary file left. By hand: openpyxl, python-docx, LibreOffice 24. Not checked: Excel, Word.

Related: docs/memory/platform/office-cell-edits.md, docs/memory/platform/office-paragraph-edits.md, docs/memory/workspace/workspace-office-edits.md, docs/memory/platform/office-overview.md
