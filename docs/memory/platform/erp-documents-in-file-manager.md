---
name: erp-documents-in-file-manager
description: Why a file the ERP module keeps (erp_doc_type set, no folder) is read-only in the file manager, the five doors that refuse it by name, and the Artifact Canvas's save that used to write over it
---

## What is an ERP document row?
- An issued invoice's PDF, a delivery note, an e-document, a receipt's picture or an expense's scan: a `files` row with `erp_doc_type <> ''` (column from 4.65, `includes/erp/archive.php`), named `erp-…`, with `folder = 0`. `get_file.php` serves it only to a signed-in user with the ERP right; to anyone else it does not exist.
- `pg_files_include_erp_document($file_ids)` (`includes/fn/files.php`) says whether any of the ids is one; it answers false on a database without the column.

## Why must every write door ask for it by name?
- A file with no folder passes `check_edit_access(0)` for staff, and a file with no folder and no `erp-` name is public. So a screen that renames, replaces, deletes or copies a file must refuse ERP rows itself, or an issued invoice could be renamed, overwritten, or copied beside itself as a public file.
- The doors that ask: `edit_files.php` (the bulk move, design flag and delete of a checked list, which until then deleted or moved an ERP row named by id), `pg_explorer_handle()` for every type in `pg_explorer_file_id_actions()` (`view_folder_and_files_f.php`), the explorer's file read in `includes/panel/explorer.php`, and the Artifact Canvas's `pg_image_editor_file()` (`includes/fn/image_editor.php`), which every open and save goes through.
- The visual designer's `designer_file` read, save and delete (`includes/panel/designer.php`) name a file by its stored name and ask `pg_panel_designer_file_erp_refused()`: a designer without the ERP right read an issued invoice there, and could overwrite or delete it (file manager permissions bug hunt).
- Since PR #517 the editor's save refuses too: a replace wrote over the picture the row named, a copy landed in folder 0; refused with the shared sentence "ERP documents are read-only in the file manager.". Test: `tests/files_erp_readonly_test.php`.
- The Workspace does not reach these rows: `ws_file_edit_target()` works on the channel folder's copies only.
- The External API's `DELETE /files/{id}` refuses them with 403 (PR #17596): it moved an issued invoice's PDF to the Recycle Bin, where emptying the bin destroyed it. The other file routes read public folders only and never see them.

## What does a new file-writing endpoint do?
- Read the row first, then `pg_files_include_erp_document(array($row['id']))` before the folder right, and refuse with the same sentence (JSON endpoints answer in JSON, status 403). A new `explorer_*` type that takes a file id goes into `pg_explorer_file_id_actions()` and the allowlist (docs/memory/core/explorer-subaction-registration.md).
