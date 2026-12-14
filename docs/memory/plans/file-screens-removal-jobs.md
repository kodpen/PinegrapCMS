---
name: file-screens-removal-jobs
description: Plan file-screens-removal, read on development 2026-12-14: who reaches Edit File and Edit Design File, what each still does alone and how its new place is drawn
---

## Edit File (`edit_file.php`): what is already in the File Manager?
- Name, folder, description, the Design File switch and a text file's contents: the file window (`#file_edit_modal` in `view_folders.php`, `explorer_file_get` / `explorer_file_save`, `includes/explorer/handle_file_window.php`). Rotate, WebP, Optimize, copy and paste, Delete and Where it is used are File Manager actions (`explorer_rotate`, `explorer_webp`, `explorer_optimize`, `explorer_paste`, `explorer_delete_files`, `explorer_file_usage`); FS1 checks each against the old screen's buttons.
- Only on the old screen: "Convert this SVG to PNG, JPEG or WebP" (format, "Create a copy instead of replacing the original"; the browser draws the picture and posts it).
- FS1 draws it in the file window for an `.svg` file: under the Design File switch, the same switch opening the same two controls, with the labels the old screen has; the window's Save sends the drawn picture, and the server writes it as the old screen does (`tests/file_replace_keeps_old_test.php`).
- `?file=N` only selects the file today. FS1 adds `&window=1`: the window opens once the file's folder is listed; a file the person may not edit shows the File Manager's own refusal toast.

## Who links to Edit File?
- The dashboard's files card (`includes/dashboard/v2/cards/files.php`, two links), widgets 7 and 18, the audit trail's file link (`includes/fn/audit_view.php`), the File Manager's own `edit_url` (`view_folder_and_files_f.php`), the title case in `includes/fn/output.php`. FS2 points each at `view_folders.php?file=N&window=1`.

## Edit Design File (`edit_design_file.php`): what does it do alone?
- For a `.css` file the Theme switch (off and locked for a system theme, one with `system_theme_css_rules` rows); the buttons Edit Theme / Edit CSS (`edit_theme_css.php`), Edit JavaScript (`edit_javascript.php`) and the editor of the other text formats (`editor_edit_file.php`); what Delete does to a system theme's rules. Designer and up only.
- FS3 draws them in the file window for a design file, for Designer and up: the Theme switch under the Design File switch with the old screen's label and hint, disabled for a system theme; one outline button in the window's head with the old label for the file's kind, opening the same editor with `send_to` back to the window. Saving and deleting keep the old screen's rules (`tests/design_file_rename_test.php`, `tests/audit_design_file_writers_test.php`).

## Who links to Edit Design File?
- The Design Files list's name link (`includes/fn/design_file_list_edit.php`), widget 7, the breadcrumbs and the redirects after a save in `edit_javascript.php`, `edit_theme_css.php` and `editor_edit_file.php`, the title case in `output.php`. FS4 points each at the window; the Design Files list and Upload Design File (`add_design_file.php`) stay.

Related: docs/memory/plans/file-screens-removal-upload.md
