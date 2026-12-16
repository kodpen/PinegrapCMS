---
name: edit-design-file-retired
description: Edit Design File (edit_design_file.php) is retired; the Design Files list, widget 7 and the code editors open the file window (view_folders.php?file=N&window=1)
module: files
---

## What was retired?
- `edit_design_file.php`, in step FS4 of the file screens removal (owner 2026-12-14, `workflow/decisions-made-product-232.md`). Its jobs are in the File Manager's file window: name, folder, description, Design File since FS1, the Theme switch and the editor button since FS3 (`ui/explorer-file-window-design-file.md`); optimize, image editor, delete (with the system theme rules) are File Manager actions.
- It is in `pg_clean_up_file_list()` (`includes/fn/files.php`), so the Cleanup tool deletes it on an updated site, and in `tests/folder_and_file_screens_retired_test.php`, which fails when a product file names it again.
- Upload Design File (`add_design_file.php`) and All Design Files (`view_design_files.php`) stay.

## Which links moved, and to where?
- To `view_folders.php?file=N&window=1`: the All Design Files name link (`pg_design_file_list_cells()`, no `send_to` any more: the window has no back arrow) and widget 7's recent design file.
- Edit JS (`edit_javascript.php`) and the plain editor (`editor_edit_file.php`): the middle breadcrumb is the file's name, opening its window; Save and close and Duplicate land in the window (the copy's window for Duplicate), their notice in `liveform('view_folder_and_files')`, which the File Manager shows as a toast.
- Edit CSS (`edit_theme_css.php`): opened with `from=edit_theme_file` its breadcrumb is All Themes › Edit Theme, else All Design Files › the file's name (the window). Duplicate opens the copy in Edit Theme when `from` is `edit_theme_file` or the file is a theme (the front-end preview edits only themes), else in the copy's window. The `from=edit_design_file` value is gone.
- The Theme Designer sends a CSS file without designer settings to Edit CSS with `from=edit_theme_file` for a theme, no `from` otherwise.
- `output.php` lost its `edit_design_file.php` menu case, `get_help_url.php` its `edit_design_file` row.

## Which tests went with it?
- The Edit Design File parts of the audit writers, button bar, canvas name and icon, db_q, design file form and list, design files screens, link encoding, missing-on-disk, blank-name, field names, list names, menu, id gate, link roles, save bar and theme file name tests. The shared rename check and save stay pinned through the quick edit.
- `tests/file_window_design_file_test.php` pins the editors' way back to the window.

Related: docs/memory/plans/file-screens-removal.md, docs/memory/ui/edit-file-retired.md, docs/memory/ui/explorer-file-window-design-file.md
