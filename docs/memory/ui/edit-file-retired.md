---
name: edit-file-retired
description: Edit File (edit_file.php) is retired; every link to it opens the File Manager's file window at view_folders.php?file=N&window=1; what moved, what the Cleanup tool deletes, which tests went
module: files
---

## What was retired?
- `edit_file.php`, in step FS2 of the file screens removal (owner 2026-12-14, `workflow/decisions-made-product-232.md`). Its jobs are in the File Manager's file window since FS1 (`ui/explorer-file-window-svg-convert.md`): name, folder, description, Design File, a text file's contents, the SVG conversion; rotate, WebP, optimize, copy, delete to the bin and Where is it used are File Manager actions.
- It is in `pg_clean_up_file_list()` (`includes/fn/files.php`), so the Cleanup tool deletes it on an updated site, and in `tests/folder_and_file_screens_retired_test.php`, which fails when a product file names it again.

## Which links moved, and to where?
- Every one to `view_folders.php?file=N&window=1`: the dashboard's files card (optimize rows and recent files, `includes/dashboard/v2/cards/files.php`), widget 7's recent file, widget 18's largest files (its `send_to` dropped: the window has no back arrow), the audit trail's Open icon (`pg_audit_view_record_url('file', N)`), the File Manager's own `edit_url` (`view_folder_and_files_f.php`) and the panel search's file result (`backend.src.js`).
- The audit trail still draws no Open icon on a design file for a viewer below Designer: the window refuses it the same way (`pg_audit_view_can_open()`).
- `output.php` lost its `edit_file.php` case of the File Manager menu row, `get_help_url.php` its `edit_file` row.

## Which tests went with it?
- `edit_file_save_test.php` and `image_save_once_test.php` (Edit File alone); Edit File's parts of the field name, destination, form, preview, withheld key, ERP, request list, picture rotate, duplicate and blank-name tests. The window's own tests cover its jobs (`explorer_handle_file_window_test.php`, `file_window_svg_convert_test.php`, `file_window_name_save_test.php`, `file_withheld_test.php`).
- `file_replace_keeps_old_test.php` now pins the window's SVG conversion: copy and replacement written whole, the SVG removed only after.
- `edit_file_header_test.php` became `file_facts_labels_test.php`: `pg_image_dimensions_label()` ("600 × 600 px") and `pg_user_display_name()` (the contact's name, else the username), both in `includes/fn/files.php` and still used by the File Manager and the design files list.

Related: docs/memory/plans/file-screens-removal.md, docs/memory/ui/file-manager-replaces-folder-and-file-screens.md
