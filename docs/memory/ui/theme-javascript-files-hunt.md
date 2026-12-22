---
name: theme-javascript-files-hunt
description: Bug hunt of Create Theme, Edit Theme, Edit JS and the All Design Files list (2026-12-18): what was fixed, what read clean, what was left
module: files
---

## What was fixed?
- Edit Theme's Save wrote any posted folder: a folder deleted after the form was drawn left the theme in no folder, unseen in the File Manager; the Recycle Bin or a folder in it put the theme there with no restore record.
- `pg_theme_file_form_validate()` now refuses a changed folder with "The folder you selected no longer exists. Please select another folder." or "A folder in the recycle bin cannot be used here.", as Create Theme does (`pg_theme_file_folder_refusal()`, pure). A theme already in such a folder keeps it when only another field changes.
- A failed record update after a rename (`pg_theme_file_form_save()`) ended in "Query failed." with the file already under its new name, so the theme named a file that was not on the disk. The file is now renamed back first, as the design file quick edit does.
- A theme an earlier fetch left in the object store showed "The file is recorded here but is not on the disk." on Edit Theme. Its Save now calls `pg_file_storage_bring_home()` (`platform/object-storage-unmovable-come-home.md`).
- Edit Theme's Folder select left out a folder in the Recycle Bin (`select_folder()` skips the bin), so a Save that changed only the description moved a theme in a binned folder to "All Pages and Files". `pg_theme_file_folder_options()` now appends that folder, selected, through `pg_folder_options_keep_binned()` (`binned-folder-kept-on-edit.md`); choosing another binned folder is still refused (#16533).
- The All Themes notice after a Save that fetched the theme home from the object store still said "The file is recorded here but is not on the disk.": `pg_theme_file_form_save()` read 'missing' before `pg_file_storage_bring_home()`. It reads it again after (#16534).
- Edit JS has no folder select; Create Theme and Upload Design Files start with no stored folder. Edit Page had the same gap, fixed by #16575's PR (`binned-folder-kept-on-edit.md`).
- Test: `tests/theme_file_save_test.php`.

## What read clean?
- Every screen gates with `validate_area_access($user, 'designer')`, checks the token before writing and prints its values with `h()`.
- The record gates refuse an unsafe or non-`.css`/`.js` stored name (`pg_design_file_name_unsafe()`, basename, extension); a posted name never reaches a path.
- Edit JS: stale save, not-UTF-8 text, unreadable file, Recycle Bin, a code array, a failed write keeping the typed code, the audit digest: all as `editor-edit-file-save-guards.md` says.
- Create Theme: missing file, taken name, folder deleted or in the bin, failed copy, failed insert removing the file; the System branch is refused on the server (`theme-screens-names-and-returns.md`).
- All Design Files: read clean by `design-files-list-hunt.md` the same day; not read again.

## What was left?
- The themes list and the Page Style picker list themes in the Recycle Bin, and Edit Theme opens them, while Edit CSS refuses them (404). Whether a theme in the bin is listed and editable is a product question; it cannot be made the live theme (`binned-page-theme-screens-hunt.md`).
- Edit Theme's rename and Create Theme's upload write over a file of the same name on the disk that has no record (`check_name_availability()` reads records only).
- The theme export writes CSV with `""` quoting while the import reads with `\` as the escape character: a value with `\"` does not come back the same. An empty escape needs PHP 7.4, the code supports 7.1.

Related: docs/memory/ui/theme-screens-names-and-returns.md, docs/memory/ui/design-file-missing-on-disk.md, docs/memory/ui/editor-edit-file-save-guards.md
